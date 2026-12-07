<?php

namespace App\Content;

use App\Models\ContentMetric;
use App\Models\ContentPost;
use App\Models\ContentProfile;
use App\Models\ContentSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Legge l'export Markdown della board Notion e lo porta nelle tabelle dei contenuti.
 *
 * L'export ha una cartella «Content Pipeline» con un file per scheda (le
 * proprietà in testa fra due «---», poi il corpo), una cartella «Allegati»
 * con i file di ogni scheda e una cartella «Pagine» con il profilo editoriale
 * e l'analisi dei risultati.
 */
class NotionExport
{
    /** Le pagine che insieme formano il profilo editoriale, nell'ordine. */
    private const PROFILE_PAGES = [
        'Profilo editoriale di Giorgio.md',
        'LinkedIn - Headline e About.md',
        'Substack Copy Bank.md',
    ];

    private const ANALYSIS_PAGE = 'Analisi profilo di Giorgio - aprile-ottobre2026.md';

    /**
     * @return array{posts: int, created: int, attachments: int, metrics: int, references: int, profile: bool, channels: array<string, int>, warnings: array<int, string>}
     */
    public function import(string $path): array
    {
        $root = $this->root($path);
        $esito = ['posts' => 0, 'created' => 0, 'attachments' => 0, 'metrics' => 0, 'references' => 0, 'profile' => false, 'channels' => [], 'warnings' => []];

        foreach (File::files($root.'/Content Pipeline') as $file) {
            if ($file->getExtension() !== 'md') {
                continue;
            }

            $this->importCard($file->getPathname(), $root, $esito);
        }

        $esito['profile'] = $this->importProfile($root.'/Pagine');
        $this->importAnalysis($root.'/Pagine/'.self::ANALYSIS_PAGE, $esito);

        return $esito;
    }

    /** La cartella che contiene «Content Pipeline», estraendo lo zip se serve. */
    private function root(string $path): string
    {
        if (is_file($path) && str_ends_with(strtolower($path), '.zip')) {
            $dest = storage_path('app/private/notion-import/'.Str::random(8));
            $zip = new ZipArchive;

            if ($zip->open($path) !== true) {
                throw new RuntimeException("Lo zip {$path} non si apre.");
            }

            $zip->extractTo($dest);
            $zip->close();
            $path = $dest;
        }

        if (is_dir($path.'/Content Pipeline')) {
            return $path;
        }

        foreach (File::directories($path) as $dir) {
            if (is_dir($dir.'/Content Pipeline')) {
                return $dir;
            }
        }

        throw new RuntimeException("In {$path} non c'è una cartella «Content Pipeline».");
    }

    /** @param array<string, mixed> $esito */
    private function importCard(string $file, string $root, array &$esito): void
    {
        [$props, $body] = $this->parse((string) file_get_contents($file));
        $key = pathinfo($file, PATHINFO_FILENAME);
        // Notion lascia una barra in coda ai nomi che finivano con un carattere speciale («Everli\\»).
        $title = rtrim(trim($props['Name'] ?? ''), '\\ ') ?: Str::after($key, ' - ');

        $urls = array_values(array_filter([$this->url($props['Live URL'] ?? ''), $this->url($props['Live URL 2'] ?? '')]));
        $status = PostStatus::fromNotion($props['Status'] ?? null, $urls !== []);
        $date = filled($props['Date'] ?? null) ? CarbonImmutable::parse($props['Date'])->setTime(9, 0) : null;

        [$body, $allegati] = $this->extractAttachments($body, $root, $key);

        $post = ContentPost::query()->firstWhere('notion_key', $key) ?? new ContentPost(['notion_key' => $key]);
        $nuovo = ! $post->exists;

        $post->fill([
            'title' => Str::limit($title, 250, ''),
            'status' => $status,
            'kind' => filled($props['Content Kind'] ?? null) ? Str::limit($props['Content Kind'], 250, '') : null,
            'body' => $body !== '' ? $body : null,
            'notes' => filled($props['Note'] ?? null) ? $props['Note'] : null,
            'planned_for' => $date,
            'published_at' => $status === PostStatus::Published ? $date : null,
            'attachments' => $allegati !== [] ? $allegati : null,
        ])->save();

        $esito['posts']++;
        $esito['created'] += $nuovo ? 1 : 0;
        $esito['attachments'] += count($allegati);

        $this->importChannels($post, (string) ($props['Platform'] ?? ''), $urls, $esito);

        foreach (['Source Link 1', 'Source Link 2', 'Source Link 3'] as $campo) {
            if (($url = $this->url($props[$campo] ?? '')) !== null) {
                ContentSource::query()->firstOrCreate(['content_post_id' => $post->id, 'kind' => 'link', 'reference' => $url]);
            }
        }
    }

    /**
     * I canali dalla proprietà «Platform» e dai link pubblicati.
     *
     * Un link dice da solo dov'è uscito; la proprietà dice dove doveva uscire.
     * Servono tutti e due: 31 schede su 97 non avevano «Platform».
     *
     * @param  array<int, string>  $urls
     * @param  array<string, mixed>  $esito
     */
    private function importChannels(ContentPost $post, string $platform, array $urls, array &$esito): void
    {
        $canali = collect(explode(',', $platform))
            ->map(fn (string $p): ?Channel => Channel::fromNotion($p))
            ->filter()
            ->unique(fn (Channel $c): string => $c->value)
            ->values();

        $perUrl = [];

        foreach ($urls as $url) {
            $canale = Channel::fromUrl($url) ?? $canali->first();

            if ($canale !== null) {
                $perUrl[$canale->value] = $url;
                $canali->push($canale);
            }
        }

        foreach ($canali->unique(fn (Channel $c): string => $c->value) as $canale) {
            $post->channels()->updateOrCreate(['channel' => $canale], [
                'user_id' => $post->user_id,
                'url' => $perUrl[$canale->value] ?? null,
                'published_at' => isset($perUrl[$canale->value]) ? $post->published_at : null,
            ]);

            $esito['channels'][$canale->value] = ($esito['channels'][$canale->value] ?? 0) + 1;
        }
    }

    /**
     * Toglie dal corpo i riferimenti a immagini e file e li copia sul disco dei contenuti.
     *
     * @return array{0: string, 1: array<int, string>}
     */
    private function extractAttachments(string $body, string $root, string $key): array
    {
        $allegati = [];
        $disco = Storage::disk(config('content.disk'));

        $body = preg_replace_callback('/^\[(?:IMAGE|FILE|VIDEO): .*?\]\((\.\.\/Allegati\/.+)\)\s*$/mu', function (array $m) use ($root, $key, $disco, &$allegati): string {
            $relativo = rawurldecode(str_replace('../', '', $m[1]));
            $sorgente = $root.'/'.$relativo;

            if (is_file($sorgente)) {
                $dest = 'content/'.Str::slug($key).'/'.basename($sorgente);
                $disco->put($dest, (string) file_get_contents($sorgente));
                $allegati[] = $dest;
            }

            return '';
        }, $body) ?? $body;

        // Le intestazioni che nell'export contenevano solo le immagini restano vuote.
        $body = preg_replace('/^#{1,3}\s*(Image|Images|Media|Video|Immagini)\s*$/mi', '', $body) ?? $body;
        $body = trim(preg_replace("/\n{3,}/", "\n\n", $body) ?? $body);

        return [$body, array_values(array_unique($allegati))];
    }

    private function importProfile(string $dir): bool
    {
        $parti = [];

        foreach (self::PROFILE_PAGES as $pagina) {
            if (is_file("{$dir}/{$pagina}")) {
                $testo = trim((string) file_get_contents("{$dir}/{$pagina}"));
                // Le emoji nei titoli delle pagine Notion non servono al modello.
                $parti[] = preg_replace('/^#\s*[^\p{L}\p{N}]*\s*/u', '# ', $testo) ?? $testo;
            }
        }

        if ($parti === []) {
            return false;
        }

        $profilo = ContentProfile::current();
        $profilo->update(['body' => implode("\n\n", $parti), 'pillars' => $profilo->pillars ?: ContentProfile::DEFAULT_PILLARS]);

        return true;
    }

    /**
     * Le tabelle «Top 5 post» dell'analisi di Scaling Tales.
     *
     * Sono le uniche statistiche per post che esistono fuori da LinkedIn, e i
     * post che ci compaiono diventano i riferimenti di tono per le bozze.
     *
     * @param  array<string, mixed>  $esito
     */
    private function importAnalysis(string $file, array &$esito): void
    {
        if (! is_file($file)) {
            $esito['warnings'][] = 'Pagina dell\'analisi non trovata: nessuna statistica importata.';

            return;
        }

        $colonna = null;

        foreach (preg_split('/\R/', (string) file_get_contents($file)) as $riga) {
            if (preg_match('/^\|\s*\*{0,2}Post\*{0,2}\s*\|.*\|\s*\*{0,2}(Impressioni|Interazioni)\*{0,2}\s*\|/u', $riga, $m)) {
                $colonna = $m[1] === 'Impressioni' ? 'impressions' : 'engagements';

                continue;
            }

            if ($colonna === null || ! str_starts_with(trim($riga), '|')) {
                if (trim($riga) !== '' && ! str_starts_with(trim($riga), '|')) {
                    $colonna = null;
                }

                continue;
            }

            if (! preg_match('/\]\(\.\.\/Content%20Pipeline\/([^)]+)\.md\)\s*\|[^|]*\|\s*([\d.]+)\s*\|/u', $riga, $m)) {
                continue;
            }

            $post = ContentPost::query()->firstWhere('notion_key', rawurldecode($m[1]));

            if ($post === null) {
                $esito['warnings'][] = 'Nell\'analisi c\'è un post che l\'export non contiene: '.rawurldecode($m[1]);

                continue;
            }

            $metrica = ContentMetric::query()->firstOrNew([
                'content_post_id' => $post->id,
                'channel' => Channel::LinkedInPost,
                'measured_on' => '2026-10-03',
                'source' => 'Scaling Tales',
            ]);
            $metrica->{$colonna} = (int) str_replace('.', '', $m[2]);
            $metrica->save();
            $esito['metrics']++;

            if (! $post->is_reference) {
                $post->update(['is_reference' => true]);
                $esito['references']++;
            }
        }
    }

    /**
     * Le proprietà in testa e il corpo, senza il titolo ripetuto.
     *
     * @return array{0: array<string, string>, 1: string}
     */
    private function parse(string $testo): array
    {
        $props = [];
        $body = $testo;

        if (preg_match('/\A---\R(.*?)\R---\R?(.*)\z/su', $testo, $m)) {
            foreach (preg_split('/\R/', $m[1]) as $riga) {
                if (str_contains($riga, ':')) {
                    [$k, $v] = explode(':', $riga, 2);
                    $props[trim($k)] = trim($v);
                }
            }

            $body = $m[2];
        }

        $body = preg_replace('/\A\s*#\s[^\n]*\n/u', '', $body) ?? $body;

        return [$props, trim($body)];
    }

    /** Notion esporta i link come «[url](url)». */
    private function url(string $valore): ?string
    {
        if (preg_match('/\((https?:\/\/[^)\s]+)\)/', $valore, $m) || preg_match('/(https?:\/\/\S+)/', $valore, $m)) {
            return $m[1];
        }

        return null;
    }
}
