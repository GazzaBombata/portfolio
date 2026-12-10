<?php

namespace App\Content;

use App\Models\ContentAccount;
use App\Models\ContentPost;
use App\Models\ContentPostChannel;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Pubblicazione sul profilo personale LinkedIn.
 *
 * Usa il prodotto «Share on LinkedIn» (permesso w_member_social) e l'accesso
 * con OpenID Connect per sapere chi è l'autore. Le statistiche dei post
 * personali non sono fra i permessi a configurazione libera: si inseriscono a
 * mano o dall'export di LinkedIn Analytics.
 */
class LinkedIn
{
    public const SCOPES = 'openid profile w_member_social';

    /** Cinque secondi per giro: tre minuti di attesa per l'elaborazione del video. */
    private const VIDEO_POLLS = 36;

    public static function configured(): bool
    {
        return filled(config('content.linkedin.client_id')) && filled(config('content.linkedin.client_secret'));
    }

    public function authorizeUrl(string $redirect, string $state): string
    {
        return 'https://www.linkedin.com/oauth/v2/authorization?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('content.linkedin.client_id'),
            'redirect_uri' => $redirect,
            'state' => $state,
            'scope' => self::SCOPES,
        ]);
    }

    /** Scambia il codice con un token e salva il collegamento. */
    public function connect(string $code, string $redirect): ContentAccount
    {
        $token = Http::asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirect,
            'client_id' => config('content.linkedin.client_id'),
            'client_secret' => config('content.linkedin.client_secret'),
        ]);

        if (! $token->successful()) {
            throw new RuntimeException('LinkedIn ha rifiutato il collegamento ('.$token->status().').');
        }

        $accessToken = (string) $token->json('access_token');
        $me = Http::withToken($accessToken)->get('https://api.linkedin.com/v2/userinfo');

        if (! $me->successful() || blank($me->json('sub'))) {
            throw new RuntimeException('LinkedIn non ha restituito il profilo ('.$me->status().').');
        }

        return ContentAccount::query()->updateOrCreate(['provider' => 'linkedin'], [
            'external_id' => $me->json('sub'),
            'name' => $me->json('name'),
            'access_token' => $accessToken,
            'expires_at' => now()->addSeconds((int) $token->json('expires_in', 0)),
        ]);
    }

    public static function account(): ?ContentAccount
    {
        return ContentAccount::query()->where('provider', 'linkedin')->first();
    }

    /**
     * Pubblica il post sul profilo e registra link e data.
     *
     * Allega la prima immagine del post, se c'è. Un errore resta scritto sul
     * canale: chi apre la scheda vede perché non è uscito.
     */
    public function publish(ContentPost $post): ContentPostChannel
    {
        $account = static::account();

        if ($account === null || $account->isExpired()) {
            throw new RuntimeException('LinkedIn non è collegato o il collegamento è scaduto: ricollegalo dal pannello.');
        }

        $canale = $post->channels()->firstOrCreate(['channel' => Channel::LinkedInPost], ['user_id' => $post->user_id]);

        if ($canale->external_id !== null) {
            throw new RuntimeException('Questo post è già stato pubblicato su LinkedIn.');
        }

        $testo = trim($post->bodyFor(Channel::LinkedInPost));

        if ($testo === '') {
            throw new RuntimeException('Il post non ha testo.');
        }

        // Prima di caricare qualunque cosa: un tag senza voce in rubrica ferma
        // tutto, e un video già caricato per un post che non esce è lavoro perso.
        $tag = Mentions::render($testo);

        if ($tag['missing'] !== []) {
            $errore = 'Tag senza voce nella rubrica: '.implode(', ', $tag['missing']).'. Su LinkedIn uscirebbero come testo semplice: aggiungili dalla Rubrica dei tag o togli la chiocciola.';
            $canale->update(['last_error' => $errore]);

            throw new RuntimeException($errore);
        }

        $autore = 'urn:li:person:'.$account->external_id;

        $corpo = [
            'author' => $autore,
            'commentary' => $tag['text'],
            'visibility' => 'PUBLIC',
            'distribution' => [
                'feedDistribution' => 'MAIN_FEED',
                'targetEntities' => [],
                'thirdPartyDistributionChannels' => [],
            ],
            'lifecycleState' => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
        ];

        $media = static::media($post);

        if ($media !== null && static::isVideo($media)) {
            $corpo['content'] = ['media' => ['id' => $this->uploadVideo($account, $autore, $media), 'title' => $post->title]];
        } elseif ($media !== null) {
            $corpo['content'] = ['media' => ['id' => $this->uploadImage($account, $autore, $media), 'altText' => $post->title]];
        }

        $risposta = $this->api($account)->post('https://api.linkedin.com/rest/posts', $corpo);

        if (! $risposta->successful()) {
            $errore = 'LinkedIn ha risposto '.$risposta->status().': '.mb_substr((string) $risposta->json('message', $risposta->body()), 0, 300);
            $canale->update(['last_error' => $errore]);

            throw new RuntimeException($errore);
        }

        $urn = (string) $risposta->header('x-restli-id');

        $canale->update([
            'external_id' => $urn,
            'url' => 'https://www.linkedin.com/feed/update/'.$urn.'/',
            'published_at' => now(),
            'last_error' => null,
        ]);

        $post->update(['status' => PostStatus::Published, 'published_at' => $post->published_at ?? now()]);

        return $canale;
    }

    /**
     * Il formato «little text» di LinkedIn tratta alcuni caratteri come
     * sintassi: un trattino basso o una parentesi non preceduti dalla barra
     * fanno sparire pezzi di testo o rifiutare il post.
     */
    public static function escape(string $testo): string
    {
        return preg_replace('/([\\\\|{}@\[\]()<>#*_~])/u', '\\\\$1', $testo) ?? $testo;
    }

    /**
     * Il primo allegato che LinkedIn sa mostrare. Un post ne porta uno solo:
     * gli altri restano nel pannello.
     */
    public static function media(ContentPost $post): ?string
    {
        foreach ($post->attachments ?? [] as $path) {
            if (preg_match('/\.(png|jpe?g|gif|mp4|mov)$/i', $path) && Storage::disk(config('content.disk'))->exists($path)) {
                return $path;
            }
        }

        return null;
    }

    public static function isVideo(string $path): bool
    {
        return (bool) preg_match('/\.(mp4|mov)$/i', $path);
    }

    /**
     * Caricamento a pezzi dell'API Videos: inizializza, manda ogni parte
     * all'indirizzo che LinkedIn indica, chiude con gli ETag delle parti e
     * aspetta che il video sia elaborato. Un post creato su un video ancora in
     * elaborazione può essere rifiutato, e un post rifiutato non si riprova da
     * solo: meglio aspettare qui.
     */
    private function uploadVideo(ContentAccount $account, string $autore, string $path): string
    {
        $contenuto = Storage::disk(config('content.disk'))->get($path);

        $init = $this->api($account)->post('https://api.linkedin.com/rest/videos?action=initializeUpload', [
            'initializeUploadRequest' => [
                'owner' => $autore,
                'fileSizeBytes' => strlen($contenuto),
                'uploadCaptions' => false,
                'uploadThumbnail' => false,
            ],
        ]);

        if (! $init->successful()) {
            throw new RuntimeException('Caricamento del video rifiutato da LinkedIn ('.$init->status().'): '.mb_substr((string) $init->json('message', $init->body()), 0, 200));
        }

        $video = (string) $init->json('value.video');
        $parti = [];

        foreach ($init->json('value.uploadInstructions', []) as $istruzione) {
            $inizio = (int) $istruzione['firstByte'];
            $pezzo = substr($contenuto, $inizio, (int) $istruzione['lastByte'] - $inizio + 1);

            $put = Http::withToken($account->access_token)->timeout(120)
                ->withBody($pezzo, 'application/octet-stream')
                ->put((string) $istruzione['uploadUrl']);

            if (! $put->successful()) {
                throw new RuntimeException('Caricamento del video non riuscito ('.$put->status().').');
            }

            $parti[] = trim((string) $put->header('ETag'), '"');
        }

        $fine = $this->api($account)->post('https://api.linkedin.com/rest/videos?action=finalizeUpload', [
            'finalizeUploadRequest' => [
                'video' => $video,
                'uploadToken' => (string) $init->json('value.uploadToken', ''),
                'uploadedPartIds' => $parti,
            ],
        ]);

        if (! $fine->successful()) {
            throw new RuntimeException('LinkedIn non ha accettato il video caricato ('.$fine->status().').');
        }

        for ($giro = 0; $giro < self::VIDEO_POLLS; $giro++) {
            $stato = (string) $this->api($account)->get('https://api.linkedin.com/rest/videos/'.rawurlencode($video))->json('status');

            if ($stato === 'AVAILABLE') {
                return $video;
            }

            if ($stato === 'PROCESSING_FAILED') {
                throw new RuntimeException('LinkedIn non è riuscito a elaborare il video: il post non è stato pubblicato.');
            }

            Sleep::for(5)->seconds();
        }

        throw new RuntimeException('Il video è ancora in elaborazione su LinkedIn dopo tre minuti: il post non è stato pubblicato.');
    }

    private function uploadImage(ContentAccount $account, string $autore, string $path): string
    {
        $init = $this->api($account)->post('https://api.linkedin.com/rest/images?action=initializeUpload', [
            'initializeUploadRequest' => ['owner' => $autore],
        ]);

        if (! $init->successful()) {
            throw new RuntimeException('Caricamento dell\'immagine rifiutato da LinkedIn ('.$init->status().').');
        }

        $put = Http::withToken($account->access_token)
            ->withBody(Storage::disk(config('content.disk'))->get($path), 'application/octet-stream')
            ->put((string) $init->json('value.uploadUrl'));

        if (! $put->successful()) {
            throw new RuntimeException('Caricamento dell\'immagine non riuscito ('.$put->status().').');
        }

        return (string) $init->json('value.image');
    }

    private function api(ContentAccount $account): PendingRequest
    {
        return Http::withToken($account->access_token)
            ->withHeaders([
                'LinkedIn-Version' => (string) config('content.linkedin.version'),
                'X-Restli-Protocol-Version' => '2.0.0',
            ])
            ->acceptJson()
            ->timeout(30);
    }
}
