<?php

namespace App\Assistant\Tools\Content;

use App\Assistant\ChangesSomething;
use App\Assistant\Tool;
use App\Assistant\ToolResult;
use App\Content\Channel;
use App\Content\PersonalTicketing;
use App\Content\PostStatus;
use App\Jobs\FetchDigestJob;
use App\Models\ContentInterview;
use App\Models\ContentPost;
use App\Models\ContentProfile;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Apre l'intervista della settimana e prepara il materiale per le domande.
 *
 * Non è programmata: parte quando la persona lo chiede in chat. Il periodo va
 * dall'intervista precedente a oggi, così una settimana saltata non lascia un
 * buco negli spunti.
 */
class StartInterviewTool implements ChangesSomething, Tool
{
    public function __construct(private readonly ?PersonalTicketing $pt = null) {}

    public function name(): string
    {
        return 'avvia_intervista';
    }

    public function description(): string
    {
        return 'Apre l\'intervista settimanale. Restituisce i post in lavorazione, le uscite programmate, gli impegni lasciati aperti dall\'intervista precedente e chiede a Personal Ticketing gli spunti della settimana (riunioni, email, eventi), che arrivano con una scheda ciascuno dopo qualche minuto. Chiamalo una volta all\'inizio di ogni intervista.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => (object) []];
    }

    public function run(array $input): ToolResult
    {
        $oggi = CarbonImmutable::now();

        $aperta = ContentInterview::query()->whereNull('finished_at')->latest('started_at')->first();
        $precedente = ContentInterview::query()->whereNotNull('finished_at')->latest('started_at')->first();

        // Un'intervista lasciata aperta oggi si riprende invece di duplicarla.
        if ($aperta !== null && $aperta->started_at->isSameDay($oggi)) {
            return ToolResult::ok($this->briefing($aperta, $precedente, riaperta: true), 'Intervista ripresa');
        }

        $since = $precedente?->started_at?->toImmutable()->startOfDay() ?? $oggi->subDays(7)->startOfDay();

        $intervista = ContentInterview::create([
            'since' => $since->toDateString(),
            'started_at' => $oggi,
        ]);

        $this->loadDigest($intervista, $since);

        return ToolResult::ok($this->briefing($intervista, $precedente, riaperta: false), 'Intervista aperta, spunti: '.$intervista->sources()->where('kind', 'personal_ticketing')->count());
    }

    /**
     * Chiede il digest e affida il ritiro a FetchDigestJob: le schede
     * richiedono qualche minuto, e l'intervista intanto comincia dal resto.
     */
    private function loadDigest(ContentInterview $intervista, CarbonImmutable $since): void
    {
        if (! PersonalTicketing::configured()) {
            $intervista->update(['digest_status' => 'skipped', 'digest_error' => 'Personal Ticketing non configurato']);

            return;
        }

        $profilo = ContentProfile::current();

        // I titoli dei post recenti, così gli argomenti proposti sono nuovi.
        $recenti = ContentPost::query()
            ->whereNot('status', PostStatus::Discarded)
            ->latest('id')
            ->limit(30)
            ->pluck('title')
            ->filter()
            ->map(fn ($t): string => mb_substr((string) $t, 0, 200))
            ->values()
            ->all();

        try {
            $id = ($this->pt ?? app(PersonalTicketing::class))->request($since, $profilo->pillarList(), $profilo->body, $recenti, PersonalTicketing::usedSources());
        } catch (Throwable $e) {
            // L'intervista va avanti anche senza: gli spunti sono un aiuto, non la base.
            $intervista->update(['digest_status' => 'failed', 'digest_error' => mb_substr($e->getMessage(), 0, 250)]);

            return;
        }

        $intervista->update(['digest_status' => 'pending', 'digest_id' => $id, 'digest_error' => null]);

        FetchDigestJob::dispatch((int) $intervista->user_id, (int) $intervista->id);
    }

    private function briefing(ContentInterview $intervista, ?ContentInterview $precedente, bool $riaperta): string
    {
        $righe = [];
        $righe[] = ($riaperta ? 'Intervista di oggi già aperta (id '.$intervista->id.'), la riprendi.' : 'Intervista aperta (id '.$intervista->id.').')
            .' Periodo considerato: dal '.$intervista->since->format('d/m/Y').' a oggi.';

        $inLavorazione = ContentPost::query()
            ->whereIn('status', [PostStatus::Draft, PostStatus::Review, PostStatus::Scheduled])
            ->orderByRaw('planned_for is null, planned_for')
            ->get();

        $righe[] = '';
        $righe[] = 'POST IN LAVORAZIONE ('.$inLavorazione->count().'):';
        foreach ($inLavorazione as $p) {
            $righe[] = "- id {$p->id} · {$p->status->label()} · ".($p->planned_for?->format('d/m H:i') ?? 'senza data')." · {$p->title}";
        }

        $righe[] = '';
        $righe[] = 'USCITE PROGRAMMATE PER SETTIMANA (obiettivo '.ContentProfile::current()->weekly_target.'):';
        for ($i = 0; $i < 3; $i++) {
            $inizio = CarbonImmutable::now()->startOfWeek()->addWeeks($i);
            $n = ContentPost::query()
                ->whereIn('status', [PostStatus::Scheduled, PostStatus::Published])
                ->whereBetween('planned_for', [$inizio, $inizio->endOfWeek()])
                ->count();
            $righe[] = '- settimana dal '.$inizio->format('d/m').": {$n}";
        }

        $impegni = $precedente?->commitments ?? [];
        $righe[] = '';
        $righe[] = 'IMPEGNI APERTI DALL\'INTERVISTA PRECEDENTE: '.($impegni === [] ? 'nessuno.' : '');
        foreach ($impegni as $impegno) {
            $righe[] = '- '.$impegno;
        }

        $spunti = $intervista->sources()->where('kind', 'personal_ticketing')->get();
        $righe[] = '';

        $righe[] = match ($intervista->digest_status) {
            'ready' => 'SPUNTI DA PERSONAL TICKETING ('.$spunti->count().'), con una scheda ciascuno. Le schede le trovi nel contesto, a ogni turno:',
            'pending' => 'SPUNTI DA PERSONAL TICKETING: in preparazione, arrivano fra qualche minuto e compariranno nel contesto da soli. Intanto comincia dai post in lavorazione e dagli impegni.',
            'failed' => 'SPUNTI DA PERSONAL TICKETING: non disponibili ('.$intervista->digest_error.'). Dillo in una riga e prosegui senza.',
            default => 'SPUNTI DA PERSONAL TICKETING: non configurato, si prosegue senza.',
        };

        foreach ($spunti as $s) {
            $tipo = match ($s->payload['source_kind'] ?? null) {
                'meeting' => 'riunione',
                'email' => 'email',
                'event' => 'evento'.(filled($s->payload['event_date'] ?? null) ? ' del '.CarbonImmutable::parse($s->payload['event_date'])->format('d/m') : ''),
                default => 'altro',
            };
            $righe[] = "- fonte {$s->id} ({$tipo}".(filled($s->payload['pillar'] ?? null) ? ', '.$s->payload['pillar'] : '')."): {$s->title}. Angolo: {$s->excerpt}";
        }

        $righe[] = '';
        $righe[] = 'Canali disponibili: '.collect(Channel::cases())->map(fn (Channel $c): string => "{$c->value} ({$c->label()})")->implode(', ').'.';

        return implode("\n", $righe);
    }
}
