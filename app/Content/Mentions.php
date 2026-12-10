<?php

namespace App\Content;

use App\Models\ContentTag;
use Illuminate\Support\Collection;

/**
 * I tag di un post, dal testo scritto qui al formato di LinkedIn.
 *
 * Nel testo si scrive @Fedespedi o @Stefano Brambilla. LinkedIn crea un tag
 * solo con @[Nome](urn:li:…): tutto il resto, @ compresa, va protetto con la
 * barra perché il formato «little text» non lo legga come sintassi. Un @ che
 * non ha una voce in rubrica è un tag che uscirebbe come testo semplice, e
 * chi legge il post se ne accorge prima di chi l'ha pubblicato: per questo la
 * pubblicazione si ferma invece di andare avanti.
 *
 * Le chiocciole degli indirizzi email non sono tag: sono precedute da una
 * lettera.
 */
class Mentions
{
    private const BEFORE = '(?<![\p{L}\p{N}._%+\-])';

    /**
     * @param  Collection<int, ContentTag>|null  $tags
     * @return array{text: string, resolved: array<int, string>, missing: array<int, string>}
     */
    public static function render(string $testo, ?Collection $tags = null): array
    {
        $tags = ($tags ?? ContentTag::query()->get())
            ->sortByDesc(fn (ContentTag $t): int => mb_strlen($t->handle))
            ->keyBy(fn (ContentTag $t): string => mb_strtolower($t->handle));

        if ($tags->isEmpty()) {
            return ['text' => LinkedIn::escape($testo), 'resolved' => [], 'missing' => self::missing($testo)];
        }

        $alternative = $tags->keys()->map(fn (string $h): string => preg_quote($h, '/'))->implode('|');
        $pezzi = preg_split('/'.self::BEFORE.'@('.$alternative.')(?![\p{L}\p{N}])/iu', $testo, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$testo];

        $uscita = '';
        $risolti = [];
        $mancanti = [];

        foreach ($pezzi as $i => $pezzo) {
            if ($i % 2 === 0) {
                $uscita .= LinkedIn::escape($pezzo);
                $mancanti = [...$mancanti, ...self::missing($pezzo)];

                continue;
            }

            $tag = $tags[mb_strtolower($pezzo)];
            $nome = str_replace(['[', ']', '(', ')'], '', $tag->linkedin_name);
            $uscita .= '@['.$nome.']('.$tag->urn.')';
            $risolti[] = $tag->handle;
        }

        return ['text' => $uscita, 'resolved' => array_values(array_unique($risolti)), 'missing' => array_values(array_unique($mancanti))];
    }

    /**
     * Le chiocciole che sembrano un tag: la parola che segue, più una seconda
     * se comincia con la maiuscola, perché quasi sempre è un cognome.
     *
     * @return array<int, string>
     */
    private static function missing(string $testo): array
    {
        preg_match_all('/'.self::BEFORE.'@([\p{L}\p{N}][\p{L}\p{N}_.\-]*(?: \p{Lu}[\p{L}\'\-]*)?)/u', $testo, $m);

        return array_map(fn (string $h): string => '@'.rtrim($h, '.'), $m[1]);
    }
}
