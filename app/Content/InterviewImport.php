<?php

namespace App\Content;

use App\Models\ContentInterview;
use App\Models\ContentPost;
use App\Models\ContentSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Il ritorno di un'intervista fatta in un'altra chat (vedi InterviewPackage).
 *
 * Due tempi: plan() legge il file e dice cosa farebbe, apply() lo fa. Il file
 * l'ha scritto un modello che non vede la board, quindi può citare un post che
 * non esiste o una fonte inventata: un errore blocca tutto, prima di toccare
 * qualunque riga, perché mezzo import è peggio di nessuno.
 *
 * Le regole sono quelle degli strumenti della chat interna: niente
 * Pubblicato senza link, niente Programmato senza data. L'intervista si
 * chiude con l'import, e un'intervista chiusa non si reimporta: è ciò che
 * impedisce di creare due volte le stesse idee caricando due volte il file.
 */
final class InterviewImport
{
    /** @var array<int, string> */
    public array $errors = [];

    /** @var array<int, string> */
    public array $warnings = [];

    /** @var array<int, string> */
    public array $actions = [];

    /** @var array<string, mixed> */
    private array $data = [];

    private ?ContentInterview $interview = null;

    public static function plan(string $raw): self
    {
        $import = new self;
        $import->read($raw);

        return $import;
    }

    public function ok(): bool
    {
        return $this->errors === [];
    }

    public function interview(): ?ContentInterview
    {
        return $this->interview;
    }

    private function read(string $raw): void
    {
        $data = json_decode(self::stripFence($raw), true);

        if (! is_array($data)) {
            $this->errors[] = 'Il testo non è un JSON valido. Copia il file o il blocco di codice così com\'è.';

            return;
        }

        $this->data = $data;

        if (($data['formato'] ?? null) !== InterviewPackage::FORMAT) {
            $this->errors[] = 'Il campo «formato» deve essere «'.InterviewPackage::FORMAT.'»: il file non viene da un pacchetto di questa versione.';
        }

        $this->interview = is_int($data['intervista_id'] ?? null)
            ? ContentInterview::query()->find($data['intervista_id'])
            : null;

        if ($this->interview === null) {
            $this->errors[] = 'Nessuna intervista con il numero indicato in «intervista_id».';

            return;
        }

        if ($this->interview->finished_at !== null) {
            $this->errors[] = 'L\'intervista '.$this->interview->id.' è già chiusa il '.$this->interview->finished_at->format('d/m/Y H:i').'. Un file si importa una volta sola.';
        }

        if (! is_string($data['riassunto'] ?? null) || blank($data['riassunto'])) {
            $this->errors[] = 'Manca il «riassunto».';
        }

        foreach ($this->list('impegni') as $i => $impegno) {
            if (! is_string($impegno)) {
                $this->errors[] = 'Impegno '.($i + 1).': deve essere un testo.';
            }
        }

        $this->readIdeas();
        $this->readPosts();

        $impegni = count(array_filter($this->list('impegni'), 'filled'));
        $this->actions[] = 'Chiudere l\'intervista del '.$this->interview->started_at->format('d/m/Y').' con il riassunto'.($impegni > 0 ? " e {$impegni} impegni" : ', senza impegni').'.';
    }

    private function readIdeas(): void
    {
        foreach ($this->list('idee') as $i => $idea) {
            $n = 'Idea '.($i + 1);

            if (! is_array($idea) || blank($idea['titolo'] ?? null) || blank($idea['angolo'] ?? null)) {
                $this->errors[] = "{$n}: servono almeno «titolo» e «angolo».";

                continue;
            }

            if (filled($idea['canale'] ?? null) && Channel::tryFrom((string) $idea['canale']) === null) {
                $this->errors[] = "{$n}: il canale «{$idea['canale']}» non esiste.";
            }

            if (filled($idea['fonte_id'] ?? null) && ! $this->isInterviewSource($idea['fonte_id'])) {
                $this->warnings[] = "{$n}: la fonte {$idea['fonte_id']} non è uno spunto di questa intervista. L'idea si crea senza collegarla.";
            }

            $bozza = filled($idea['bozza'] ?? null) ? (string) $idea['bozza'] : null;
            $this->actions[] = 'Creare '.($bozza ? 'la bozza' : 'l\'idea').' «'.$idea['titolo'].'»'.($bozza ? ' ('.PostCheck::words($bozza).' parole)' : '').'.';

            if ($bozza !== null) {
                $this->checkText($n, $bozza);
            }
        }
    }

    private function readPosts(): void
    {
        foreach ($this->list('post') as $i => $modifica) {
            $n = 'Post '.($i + 1);

            if (! is_array($modifica) || ! is_int($modifica['post_id'] ?? null)) {
                $this->errors[] = "{$n}: manca «post_id».";

                continue;
            }

            $post = ContentPost::query()->find($modifica['post_id']);

            if ($post === null) {
                $this->errors[] = "{$n}: nessun post con numero {$modifica['post_id']}.";

                continue;
            }

            if ($post->status === PostStatus::Published) {
                $this->errors[] = "Post {$post->id} «{$post->title}»: è già pubblicato e da qui non si modifica.";

                continue;
            }

            $stato = null;
            if (filled($modifica['stato'] ?? null)) {
                $stato = PostStatus::tryFrom((string) $modifica['stato']);

                if ($stato === null) {
                    $this->errors[] = "Post {$post->id}: lo stato «{$modifica['stato']}» non esiste.";

                    continue;
                }

                if ($stato === PostStatus::Published) {
                    $this->errors[] = "Post {$post->id}: un post diventa Pubblicato solo con il suo link, dalla pubblicazione o dal pannello.";

                    continue;
                }
            }

            $data = null;
            if (filled($modifica['data_prevista'] ?? null)) {
                $data = self::date((string) $modifica['data_prevista']);

                if ($data === null) {
                    $this->errors[] = "Post {$post->id}: la data «{$modifica['data_prevista']}» non è nel formato AAAA-MM-GG HH:MM.";

                    continue;
                }
            }

            if ($stato === PostStatus::Scheduled && $data === null && $post->planned_for === null) {
                $this->errors[] = "Post {$post->id}: per programmarlo serve una data prevista.";

                continue;
            }

            $cambi = array_filter([
                $stato ? 'stato '.$post->status->label().' → '.$stato->label() : null,
                $data ? 'data '.$data->format('d/m/Y H:i') : null,
                filled($modifica['titolo'] ?? null) ? 'titolo «'.$modifica['titolo'].'»' : null,
                filled($modifica['pilastro'] ?? null) ? 'pilastro '.$modifica['pilastro'] : null,
                filled($modifica['note'] ?? null) ? 'note' : null,
                filled($modifica['testo'] ?? null) ? 'testo nuovo ('.PostCheck::words((string) $modifica['testo']).' parole)' : null,
            ]);

            if ($cambi === []) {
                $this->warnings[] = "Post {$post->id} «{$post->title}»: nessun campo da cambiare, lo salto.";

                continue;
            }

            $this->actions[] = "Aggiornare il post {$post->id} «{$post->title}»: ".implode(', ', $cambi).'.';

            if (filled($modifica['testo'] ?? null)) {
                $this->checkText("Post {$post->id}", (string) $modifica['testo'], $post);
            }
        }
    }

    /** Il controllo delle bozze, come dopo salva_bozza: gli errori si segnalano, non bloccano. */
    private function checkText(string $chi, string $testo, ?ContentPost $post = null): void
    {
        $errori = collect(PostCheck::run($testo, $post))->where('level', 'error');

        if ($errori->isNotEmpty()) {
            $this->warnings[] = "{$chi}: il controllo del testo trova ".$errori->count().' cose da correggere ('.$errori->pluck('message')->implode('; ').').';
        }
    }

    public function apply(): void
    {
        if (! $this->ok() || $this->interview === null) {
            throw new \LogicException('Un import con errori non si applica.');
        }

        $intervista = $this->interview;

        DB::transaction(function () use ($intervista): void {
            foreach ($this->list('idee') as $idea) {
                $this->createIdea($intervista, $idea);
            }

            foreach ($this->list('post') as $modifica) {
                $this->updatePost($modifica);
            }

            $intervista->update([
                'finished_at' => now(),
                'summary' => trim((string) $this->data['riassunto']),
                'commitments' => array_values(array_filter(array_map('trim', $this->list('impegni')), 'filled')),
            ]);
        });
    }

    /** @param  array<string, mixed>  $idea */
    private function createIdea(ContentInterview $intervista, array $idea): void
    {
        $bozza = filled($idea['bozza'] ?? null) ? (string) $idea['bozza'] : null;

        $post = ContentPost::create([
            'title' => mb_substr(trim((string) $idea['titolo']), 0, 250),
            'status' => $bozza ? PostStatus::Draft : PostStatus::Idea,
            'pillar' => filled($idea['pilastro'] ?? null) ? (string) $idea['pilastro'] : null,
            'notes' => (string) $idea['angolo'],
            'body' => $bozza,
            'content_interview_id' => $intervista->id,
        ]);

        if (filled($idea['canale'] ?? null) && ($canale = Channel::tryFrom((string) $idea['canale'])) !== null) {
            $post->channels()->create(['user_id' => $post->user_id, 'channel' => $canale]);
        }

        if (filled($idea['estratto'] ?? null)) {
            ContentSource::create([
                'content_post_id' => $post->id,
                'content_interview_id' => $intervista->id,
                'kind' => 'interview',
                'title' => 'Dall\'intervista del '.$intervista->started_at->format('d/m/Y'),
                'excerpt' => (string) $idea['estratto'],
            ]);
        }

        if (filled($idea['fonte_id'] ?? null) && $this->isInterviewSource($idea['fonte_id'])) {
            ContentSource::query()->whereKey((int) $idea['fonte_id'])->update(['content_post_id' => $post->id]);
        }
    }

    /** @param  array<string, mixed>  $modifica */
    private function updatePost(array $modifica): void
    {
        $post = ContentPost::query()->find($modifica['post_id']);
        $stato = filled($modifica['stato'] ?? null) ? PostStatus::from((string) $modifica['stato']) : null;
        $testo = filled($modifica['testo'] ?? null) ? (string) $modifica['testo'] : null;

        // Un testo approvato su un'idea la fa diventare bozza, come salva_bozza.
        if ($stato === null && $testo !== null && $post->status === PostStatus::Idea) {
            $stato = PostStatus::Draft;
        }

        $post->fill(array_filter([
            'status' => $stato,
            'planned_for' => filled($modifica['data_prevista'] ?? null) ? self::date((string) $modifica['data_prevista']) : null,
            'title' => filled($modifica['titolo'] ?? null) ? mb_substr(trim((string) $modifica['titolo']), 0, 250) : null,
            'pillar' => filled($modifica['pilastro'] ?? null) ? (string) $modifica['pilastro'] : null,
            'notes' => filled($modifica['note'] ?? null) ? (string) $modifica['note'] : null,
            'body' => $testo,
        ], fn ($v): bool => $v !== null))->save();
    }

    private function isInterviewSource(mixed $id): bool
    {
        return is_numeric($id) && ContentSource::query()
            ->whereKey((int) $id)
            ->where('content_interview_id', $this->interview?->id)
            ->where('kind', 'personal_ticketing')
            ->exists();
    }

    /** @return array<int, mixed> */
    private function list(string $chiave): array
    {
        $valore = $this->data[$chiave] ?? [];

        return is_array($valore) ? array_values($valore) : [];
    }

    private static function date(string $valore): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m-d H:i', trim($valore)) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * ChatGPT e Claude spesso mettono il JSON in un blocco di codice anche
     * quando gli si chiede un file: chi incolla la risposta intera non deve
     * ripulirla a mano.
     */
    private static function stripFence(string $raw): string
    {
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/su', $raw, $m) === 1) {
            return $m[1];
        }

        return trim($raw);
    }
}
