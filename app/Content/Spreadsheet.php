<?php

namespace App\Content;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Legge le righe di un CSV o di un XLSX, foglio per foglio, come testo.
 *
 * L'XLSX si legge direttamente dal suo XML: per un export di statistiche
 * servono le celle e basta, e una libreria per fogli di calcolo sarebbe una
 * dipendenza in più per poche decine di righe.
 */
class Spreadsheet
{
    /** @return array<string, array<int, array<int, string>>> nome del foglio => righe */
    public static function read(string $path, ?string $originalName = null): array
    {
        $nome = strtolower($originalName ?? $path);

        if (str_ends_with($nome, '.xlsx') || self::looksLikeZip($path)) {
            return self::xlsx($path);
        }

        return ['csv' => self::csv($path)];
    }

    /** @return array<int, array<int, string>> */
    private static function csv(string $path): array
    {
        $handle = fopen($path, 'r');
        $prima = (string) fgets($handle);
        rewind($handle);
        $sep = substr_count($prima, ';') > substr_count($prima, ',') ? ';' : ',';

        $righe = [];
        while (($riga = fgetcsv($handle, 0, $sep)) !== false) {
            $righe[] = array_map(fn ($v): string => trim((string) $v, " \t\n\r\0\x0B\u{FEFF}"), $riga);
        }
        fclose($handle);

        return $righe;
    }

    /** @return array<string, array<int, array<int, string>>> */
    private static function xlsx(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException('Il file non è un XLSX leggibile.');
        }

        $condivise = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            foreach (self::xml($xml)->si as $si) {
                // Una stringa con formattazione è spezzata in più <r><t>: si ricompone.
                $condivise[] = isset($si->t) ? (string) $si->t : implode('', array_map(fn ($r): string => (string) $r->t, iterator_to_array($si->r, false)));
            }
        }

        $nomi = self::sheetNames($zip);
        $fogli = [];

        for ($i = 1; ($xml = $zip->getFromName("xl/worksheets/sheet{$i}.xml")) !== false; $i++) {
            $righe = [];

            foreach (self::xml($xml)->sheetData->row as $row) {
                $riga = [];

                foreach ($row->c as $c) {
                    $indice = self::columnIndex((string) $c['r']);
                    $tipo = (string) $c['t'];
                    $valore = match ($tipo) {
                        's' => $condivise[(int) $c->v] ?? '',
                        'inlineStr' => (string) $c->is->t,
                        default => (string) $c->v,
                    };
                    $riga[$indice] = trim($valore);
                }

                if ($riga !== []) {
                    $max = max(array_keys($riga));
                    $righe[] = array_replace(array_fill(0, $max + 1, ''), $riga);
                }
            }

            $fogli[$nomi[$i - 1] ?? "foglio {$i}"] = $righe;
        }

        $zip->close();

        return $fogli;
    }

    /** @return array<int, string> */
    private static function sheetNames(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/workbook.xml');

        if ($xml === false) {
            return [];
        }

        return array_map(fn ($s): string => (string) $s['name'], iterator_to_array(self::xml($xml)->sheets->sheet, false));
    }

    /** «C7» → 2. */
    private static function columnIndex(string $ref): int
    {
        $lettere = preg_replace('/\d/', '', $ref) ?: 'A';
        $n = 0;

        foreach (str_split($lettere) as $l) {
            $n = $n * 26 + (ord($l) - 64);
        }

        return $n - 1;
    }

    private static function xml(string $xml): SimpleXMLElement
    {
        // Il namespace di default dei fogli Excel va tolto, altrimenti ogni
        // accesso agli elementi andrebbe fatto con children($ns).
        return new SimpleXMLElement(preg_replace('/\sxmlns="[^"]+"/', '', $xml, 1) ?? $xml);
    }

    public static function looksLikeZip(string $path): bool
    {
        $h = fopen($path, 'r');
        $magic = (string) fread($h, 2);
        fclose($h);

        return $magic === 'PK';
    }
}
