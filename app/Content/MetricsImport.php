<?php

namespace App\Content;

use App\Models\ContentMetric;
use App\Models\ContentPostChannel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Importa le statistiche dei post da un export di LinkedIn (XLSX) o da un CSV.
 *
 * L'export di LinkedIn non si ritocca: il foglio dei post migliori ha due
 * tabelle affiancate, una per interazioni e una per impressioni, ciascuna con
 * il link del post e la data. Qui si cerca in ogni foglio la riga di
 * intestazione, si separano i blocchi (ognuno comincia da una colonna con il
 * link) e si uniscono le righe dello stesso post.
 *
 * Un post si abbina per link. Se il link non torna (nella board ci sono i link
 * brevi lnkd.in, nell'export quelli lunghi), si abbina per data, ma solo se
 * quel giorno su LinkedIn è uscito un post solo: con due post nello stesso
 * giorno abbinare vorrebbe dire indovinare.
 */
class MetricsImport
{
    private const COLUMNS = [
        'url' => ['post url', 'url del post', 'url post', 'url', 'link', 'link del post', 'post link', 'indirizzo'],
        'date' => ['post publish date', 'data di pubblicazione del post', 'data di pubblicazione', 'data pubblicazione', 'data', 'date', 'publish date', 'rilevato il'],
        'impressions' => ['impressions', 'impressioni', 'visualizzazioni', 'views'],
        'engagements' => ['engagements', 'interazioni', 'engagement'],
        'reactions' => ['reazioni', 'reactions', 'like', 'likes'],
        'comments' => ['commenti', 'comments'],
        'shares' => ['condivisioni', 'shares', 'reposts', 'diffusioni'],
    ];

    /** @return array{imported: int, unmatched: array<int, string>} */
    public function import(string $path, ?string $originalName = null): array
    {
        $righe = $this->rows(Spreadsheet::read($path, $originalName));
        $fonte = Spreadsheet::looksLikeZip($path) ? 'linkedin' : 'csv';
        $esito = ['imported' => 0, 'unmatched' => []];

        if ($righe === null) {
            $esito['unmatched'][] = 'Nel file non c\'è una tabella con il link del post (Post URL, URL o Link).';

            return $esito;
        }

        foreach ($righe as $url => $riga) {
            $canale = $this->match($url, $riga['date'] ?? null);

            if ($canale === null) {
                $esito['unmatched'][] = $url;

                continue;
            }

            ContentMetric::query()->updateOrCreate([
                'content_post_id' => $canale->content_post_id,
                'channel' => $canale->channel,
                'measured_on' => CarbonImmutable::today()->toDateString(),
                'source' => $fonte,
            ], array_intersect_key($riga, array_flip(['impressions', 'engagements', 'reactions', 'comments', 'shares'])));

            $esito['imported']++;
        }

        return $esito;
    }

    /**
     * Le righe di tutti i fogli, unite per link.
     *
     * @param  array<string, array<int, array<int, string>>>  $fogli
     * @return array<string, array<string, mixed>>|null
     */
    private function rows(array $fogli): ?array
    {
        $trovato = false;
        $perUrl = [];

        foreach ($fogli as $righe) {
            foreach ($righe as $i => $riga) {
                $campi = array_map(fn (string $h): ?string => $this->field($h), $riga);

                if (! in_array('url', $campi, true)) {
                    continue;
                }

                $trovato = true;
                $inglese = (bool) preg_grep('/^(post url|post publish date|impressions|engagements)$/i', $riga);

                foreach ($this->blocks($campi) as $blocco) {
                    foreach (array_slice($righe, $i + 1) as $dati) {
                        $url = trim((string) ($dati[$blocco['url']] ?? ''));

                        if (! str_starts_with($url, 'http')) {
                            continue;
                        }

                        foreach ($blocco as $campo => $col) {
                            $valore = trim((string) ($dati[$col] ?? ''));

                            if ($campo === 'url' || $valore === '') {
                                continue;
                            }

                            $perUrl[$url][$campo] = $campo === 'date'
                                ? $this->date($valore, $inglese)
                                : (int) preg_replace('/\D/', '', $valore);
                        }
                    }
                }

                break;
            }
        }

        return $trovato ? $perUrl : null;
    }

    /**
     * Ogni colonna «url» apre un blocco che arriva fino alla successiva.
     *
     * @param  array<int, ?string>  $campi
     * @return array<int, array<string, int>>
     */
    private function blocks(array $campi): array
    {
        $blocchi = [];

        foreach ($campi as $col => $campo) {
            if ($campo === 'url') {
                $blocchi[] = ['url' => $col];
            } elseif ($campo !== null && $blocchi !== [] && ! isset($blocchi[array_key_last($blocchi)][$campo])) {
                $blocchi[array_key_last($blocchi)][$campo] = $col;
            }
        }

        return $blocchi;
    }

    private function field(string $intestazione): ?string
    {
        $h = mb_strtolower(trim($intestazione));

        foreach (self::COLUMNS as $campo => $nomi) {
            if (in_array($h, $nomi, true)) {
                return $campo;
            }
        }

        return null;
    }

    private function match(string $url, ?CarbonImmutable $data): ?ContentPostChannel
    {
        $pulito = rtrim(strtok($url, '?'), '/');

        $canale = ContentPostChannel::query()
            ->whereIn('url', [$url, $pulito, $pulito.'/'])
            ->first();

        if ($canale !== null) {
            return $canale;
        }

        // Il link lungo di LinkedIn contiene l'id dell'attività: se il canale lo conosce, è lui.
        if (preg_match('/urn:li:(?:activity|share|ugcPost):\d+/', $url, $m)) {
            $canale = ContentPostChannel::query()->where('url', 'like', '%'.$m[0].'%')->orWhere('external_id', $m[0])->first();

            if ($canale !== null) {
                return $canale;
            }
        }

        if ($data === null) {
            return null;
        }

        /** @var Collection<int, ContentPostChannel> $stessoGiorno */
        $stessoGiorno = ContentPostChannel::query()
            ->where('channel', Channel::LinkedInPost)
            ->whereHas('post', fn ($q) => $q->whereDate('published_at', $data->toDateString()))
            ->get();

        if ($stessoGiorno->count() !== 1) {
            return null;
        }

        $canale = $stessoGiorno->first();

        // Il link lungo sostituisce quello breve: la prossima volta si abbina per link.
        if ($canale->url === null || str_contains($canale->url, 'lnkd.in')) {
            $canale->update(['url' => $url]);
        }

        return $canale;
    }

    /**
     * Le date dell'export arrivano come numero seriale di Excel o come testo.
     * Il testo di un export in inglese è mese/giorno/anno, in italiano il contrario.
     */
    private function date(string $valore, bool $inglese): ?CarbonImmutable
    {
        if (is_numeric($valore)) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $valore);
        }

        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $valore, $m)) {
            [$a, $b] = [(int) $m[1], (int) $m[2]];
            [$mese, $giorno] = ($inglese && $a <= 12) || $b > 12 ? [$a, $b] : [$b, $a];

            return CarbonImmutable::create((int) $m[3], $mese, $giorno);
        }

        try {
            return CarbonImmutable::parse($valore)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
