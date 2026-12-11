<?php

namespace App\Jobs;

use App\Content\PersonalTicketing;
use App\Models\ContentInterview;
use App\Models\ContentSource;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Ritira il digest di Personal Ticketing quando è pronto.
 *
 * Dal 07/12/2026 il digest contiene una scheda per argomento e richiede
 * qualche minuto: aspettarlo dentro avvia_intervista teneva fermo il turno
 * dell'assistente, e oltre i due minuti l'intervista partiva senza spunti.
 * Qui si guarda una volta sola e, se non è pronto, il job si rimette in coda
 * fra mezzo minuto. Ogni giro dura una richiesta HTTP, mai un'attesa.
 *
 * Gli spunti finiscono fra le fonti dell'intervista: ContentPrompt li rilegge
 * a ogni turno, quindi compaiono nell'intervista appena arrivano.
 */
class FetchDigestJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    /** Mezzo minuto per giro, al massimo per mezz'ora. */
    public const DELAY_SECONDS = 30;

    public const MAX_ATTEMPTS = 60;

    public function __construct(
        public readonly int $userId,
        public readonly int $interviewId,
        public readonly int $attempt = 1,
    ) {}

    public function handle(PersonalTicketing $pt): void
    {
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        // Nei test e con la coda sync il job gira dentro una richiesta: chi era
        // collegato prima torna al suo posto alla fine.
        $prima = Auth::user();
        Auth::setUser($user);

        try {
            $intervista = ContentInterview::query()->find($this->interviewId);

            if ($intervista === null || $intervista->digest_status !== 'pending' || $intervista->digest_id === null) {
                return;
            }

            try {
                $digest = $pt->fetch((int) $intervista->digest_id);
            } catch (Throwable $e) {
                $intervista->update(['digest_status' => 'failed', 'digest_error' => mb_substr($e->getMessage(), 0, 250)]);

                return;
            }

            if ($digest === null) {
                if ($this->attempt >= self::MAX_ATTEMPTS) {
                    $intervista->update(['digest_status' => 'failed', 'digest_error' => 'Il digest di Personal Ticketing non è pronto dopo mezz\'ora.']);

                    return;
                }

                self::dispatch($this->userId, $this->interviewId, $this->attempt + 1)->delay(now()->addSeconds(self::DELAY_SECONDS));

                return;
            }

            DB::transaction(function () use ($intervista, $digest): void {
                foreach ($digest['items'] as $item) {
                    ContentSource::create([
                        'content_interview_id' => $intervista->id,
                        'kind' => 'personal_ticketing',
                        // session:686 or ticket:12592: once the idea becomes a
                        // card, the next digest leaves that source out.
                        'reference' => is_string($item['source_ref'] ?? null) && preg_match('/^(session|ticket):\d+$/', $item['source_ref']) ? $item['source_ref'] : null,
                        'title' => mb_substr((string) $item['theme'], 0, 250),
                        'excerpt' => (string) ($item['angle'] ?? ''),
                        'payload' => [
                            'pillar' => $item['pillar'] ?? null,
                            'source_kind' => $item['source_kind'] ?? null,
                            'event_date' => $item['event_date'] ?? null,
                            'dossier' => $item['dossier'] ?? null,
                        ],
                    ]);
                }

                $intervista->update(['digest_status' => 'ready', 'digest_error' => null]);
            });
        } finally {
            $prima !== null ? Auth::setUser($prima) : Auth::forgetGuards();
        }
    }
}
