<?php

namespace App\Content;

use App\Models\ContentMetric;
use App\Models\ContentPostChannel;
use Carbon\CarbonImmutable;

/**
 * Importa statistiche da un CSV: una riga per post, abbinata dal link.
 *
 * Le colonne si riconoscono dal nome, in italiano o in inglese, perché il file
 * di solito nasce da un export di LinkedIn ricopiato o rinominato a mano. Le
 * righe che non corrispondono a nessun post si contano e si dicono, non si
 * scartano in silenzio.
 */
class MetricsCsv
{
    private const COLUMNS = [
        'url' => ['url', 'link', 'post url', 'post link', 'indirizzo'],
        'date' => ['data', 'date', 'rilevato il', 'measured_on'],
        'impressions' => ['impressioni', 'impressions', 'visualizzazioni', 'views'],
        'reactions' => ['reazioni', 'reactions', 'like', 'likes', 'interazioni', 'engagements'],
        'comments' => ['commenti', 'comments'],
        'shares' => ['condivisioni', 'shares', 'reposts', 'diffusioni'],
    ];

    /** @return array{imported: int, unmatched: array<int, string>} */
    public function import(string $path): array
    {
        $handle = fopen($path, 'r');
        $prima = (string) fgets($handle);
        $sep = substr_count($prima, ';') > substr_count($prima, ',') ? ';' : ',';
        $header = array_map(fn ($h): string => mb_strtolower(trim((string) $h, " \t\n\r\0\x0B\u{FEFF}\"")), str_getcsv($prima, $sep));

        $indice = [];
        foreach (self::COLUMNS as $campo => $nomi) {
            foreach ($header as $i => $h) {
                if (in_array($h, $nomi, true)) {
                    $indice[$campo] = $i;
                    break;
                }
            }
        }

        $esito = ['imported' => 0, 'unmatched' => []];

        if (! isset($indice['url'])) {
            fclose($handle);
            $esito['unmatched'][] = 'Nel file manca la colonna del link (url o link).';

            return $esito;
        }

        while (($riga = fgetcsv($handle, 0, $sep)) !== false) {
            $url = trim((string) ($riga[$indice['url']] ?? ''));

            if ($url === '') {
                continue;
            }

            $canale = ContentPostChannel::query()->where('url', $url)
                ->orWhere('url', rtrim($url, '/').'/')->orWhere('url', rtrim($url, '/'))->first();

            if ($canale === null) {
                $esito['unmatched'][] = $url;

                continue;
            }

            $numero = fn (string $campo): ?int => isset($indice[$campo]) && trim((string) ($riga[$indice[$campo]] ?? '')) !== ''
                ? (int) preg_replace('/\D/', '', (string) $riga[$indice[$campo]])
                : null;

            $data = isset($indice['date']) && filled($riga[$indice['date']] ?? null)
                ? $this->date((string) $riga[$indice['date']])
                : CarbonImmutable::today();

            ContentMetric::query()->updateOrCreate([
                'content_post_id' => $canale->content_post_id,
                'channel' => $canale->channel,
                'measured_on' => $data->toDateString(),
                'source' => 'csv',
            ], [
                'impressions' => $numero('impressions'),
                'reactions' => $numero('reactions'),
                'comments' => $numero('comments'),
                'shares' => $numero('shares'),
            ]);

            $esito['imported']++;
        }

        fclose($handle);

        return $esito;
    }

    private function date(string $valore): CarbonImmutable
    {
        $valore = trim($valore);

        return preg_match('#^\d{1,2}/\d{1,2}/\d{4}$#', $valore)
            ? CarbonImmutable::createFromFormat('d/m/Y', $valore)->startOfDay()
            : CarbonImmutable::parse($valore)->startOfDay();
    }
}
