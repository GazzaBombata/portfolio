<?php

namespace App\Content;

use App\Models\ContentProfile;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Il digest di spunti che Personal Ticketing prepara dalle riunioni e dalle
 * email della settimana.
 *
 * Da qui si legge e basta. Trascrizioni e testi delle email restano in
 * Personal Ticketing: arrivano solo tema, angolo e pilastro di ogni spunto,
 * già resi anonimi e controllati là, dove si sa quale cliente c'è dietro.
 *
 * Il digest richiede una chiamata al modello, quindi Personal Ticketing lo
 * prepara in coda: si chiede, poi si torna a guardare finché non è pronto.
 *
 * Indirizzo e token sono del profilo di chi fa l'intervista: il token apre le
 * riunioni di una persona sola, e non può valere per tutta l'applicazione.
 */
class PersonalTicketing
{
    public static function configured(): bool
    {
        return ContentProfile::current()->personalTicketingReady();
    }

    /**
     * @param  array<int, string>  $pillars
     * @return array{items: array<int, array{theme: string, angle: string, pillar: ?string, source_kind: string, event_date: ?string}>, until: ?string}
     */
    public function digest(CarbonInterface $since, array $pillars): array
    {
        if (! static::configured()) {
            throw new RuntimeException('Personal Ticketing non è configurato: indirizzo e token si impostano nel Profilo editoriale.');
        }

        $risposta = $this->client()->post('/api/content-digests', [
            'since' => $since->toDateString(),
            'pillars' => array_values($pillars),
        ]);

        $this->ensureOk($risposta->status(), 'la richiesta del digest');

        $id = $risposta->json('id');
        $ogni = max(0, (int) config('content.personal_ticketing.poll_every'));
        $scadenza = microtime(true) + (int) config('content.personal_ticketing.poll_for');

        do {
            $stato = $this->client()->get("/api/content-digests/{$id}");
            $this->ensureOk($stato->status(), 'la lettura del digest');

            $digest = $stato->json();

            if (($digest['status'] ?? null) === 'ready') {
                return [
                    'items' => array_values(array_filter(
                        $digest['items'] ?? [],
                        fn ($i): bool => is_array($i) && filled($i['theme'] ?? null),
                    )),
                    'until' => $digest['until'] ?? null,
                ];
            }

            if (($digest['status'] ?? null) === 'failed') {
                throw new RuntimeException('Personal Ticketing non è riuscito a preparare il digest: '.($digest['error'] ?? 'errore non indicato').'.');
            }

            if ($ogni > 0) {
                sleep($ogni);
            }
        } while (microtime(true) < $scadenza);

        throw new RuntimeException('Il digest di Personal Ticketing non è pronto dopo '.config('content.personal_ticketing.poll_for').' secondi.');
    }

    private function client(): PendingRequest
    {
        $profilo = ContentProfile::current();

        return Http::baseUrl(rtrim((string) $profilo->personal_ticketing_url, '/'))
            ->withToken((string) $profilo->personal_ticketing_token)
            ->acceptJson()
            ->timeout(20);
    }

    private function ensureOk(int $status, string $cosa): void
    {
        if ($status >= 200 && $status < 300) {
            return;
        }

        throw new RuntimeException(match ($status) {
            401 => "Personal Ticketing ha rifiutato il token durante {$cosa}: va rigenerato.",
            403 => "Il token non ha il permesso content:read ({$cosa}).",
            default => "Personal Ticketing ha risposto {$status} durante {$cosa}.",
        });
    }
}
