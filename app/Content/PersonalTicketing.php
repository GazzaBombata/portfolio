<?php

namespace App\Content;

use App\Models\ContentProfile;
use App\Models\ContentSource;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Il digest di spunti che Personal Ticketing prepara dalle riunioni e dalle
 * email della settimana.
 *
 * Da qui si legge e basta. Dal 07/12/2026 ogni spunto arriva con una scheda
 * di approfondimento scritta da Personal Ticketing dopo aver letto la fonte
 * per intero. La scheda NON è anonima: contiene nomi e dettagli veri, che si
 * tolgono quando si scrive il post pubblico.
 *
 * Personal Ticketing lo prepara in coda in qualche minuto: si chiede, poi lo
 * ritira FetchDigestJob.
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
     * Chiede un digest e ne restituisce l'id. La preparazione richiede
     * qualche minuto: lo ritira FetchDigestJob.
     *
     * Insieme ai pilastri vanno il profilo editoriale e i titoli dei post
     * recenti, così Personal Ticketing non ripropone argomenti già scritti.
     *
     * Le fonti già diventate card (`session:686`, `ticket:12592`) vanno
     * escluse: dalla stessa riunione non serve un secondo spunto.
     *
     * @param  array<int, string>  $pillars
     * @param  array<int, string>  $recentPosts
     * @param  array<int, string>  $exclude
     */
    public function request(CarbonInterface $since, array $pillars, ?string $profile = null, array $recentPosts = [], array $exclude = []): int
    {
        if (! static::configured()) {
            throw new RuntimeException('Personal Ticketing non è configurato: indirizzo e token si impostano nel Profilo editoriale.');
        }

        $risposta = $this->client()->post('/api/content-digests', array_filter([
            'since' => $since->toDateString(),
            'pillars' => array_values($pillars),
            'profile' => filled($profile) ? mb_substr(trim((string) $profile), 0, 20000) : null,
            'recent_posts' => $recentPosts !== [] ? array_values($recentPosts) : null,
            'exclude' => $exclude !== [] ? array_values($exclude) : null,
        ], fn ($v): bool => $v !== null));

        $this->ensureOk($risposta->status(), 'la richiesta del digest');

        return (int) $risposta->json('id');
    }

    /**
     * Il digest, se è pronto; null se è ancora in preparazione.
     *
     * @return array{items: array<int, array{theme: string, angle: string, dossier: ?string, pillar: ?string, source_kind: string, event_date: ?string}>, until: ?string}|null
     */
    public function fetch(int $id): ?array
    {
        $stato = $this->client()->get("/api/content-digests/{$id}");
        $this->ensureOk($stato->status(), 'la lettura del digest');

        $digest = $stato->json();

        if (($digest['status'] ?? null) === 'failed') {
            throw new RuntimeException('Personal Ticketing non è riuscito a preparare il digest: '.($digest['error'] ?? 'errore non indicato').'.');
        }

        if (($digest['status'] ?? null) !== 'ready') {
            return null;
        }

        return [
            'items' => array_values(array_filter(
                $digest['items'] ?? [],
                fn ($i): bool => is_array($i) && filled($i['theme'] ?? null),
            )),
            'until' => $digest['until'] ?? null,
        ];
    }

    /**
     * The meetings and tickets that already became a card, made by the
     * nightly round through the MCP server or by hand from a digest idea.
     * A discarded card frees its source.
     *
     * @return array<int, string>
     */
    public static function usedSources(): array
    {
        return ContentSource::query()
            ->where('kind', 'personal_ticketing')
            ->whereNotNull('reference')
            ->whereHas('post', fn ($q) => $q->where('status', '!=', PostStatus::Discarded->value))
            ->where('created_at', '>=', now()->subDays(180))
            ->distinct()
            ->limit(500)
            ->pluck('reference')
            ->all();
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
