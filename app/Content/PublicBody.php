<?php

namespace App\Content;

/**
 * Il testo di un post come lo vede chi legge l'archivio pubblico.
 *
 * I post scritti su Notion tengono nello stesso campo il testo uscito e il
 * materiale di lavoro: spunti, note, titoli alternativi, primo commento. Il
 * testo uscito sta sotto il titolo «Copy», e l'archivio mostra solo quello.
 * Nel pannello il post resta intero.
 */
final class PublicBody
{
    /** I titoli che aprono materiale di lavoro, a qualunque livello. */
    private const INTERNAL = '/^#{1,6}\s*(spunt[oi]|note|appunti|opzione \d+|copy proposto|primo commento|carosello foto)\s*:?\s*$/iu';

    public static function from(?string $body): string
    {
        $righe = preg_split('/\R/u', (string) $body) ?: [];
        $copy = null;

        foreach ($righe as $i => $riga) {
            if (preg_match('/^#\s*copy\s*$/iu', $riga) === 1) {
                $copy = $i;
                break;
            }
        }

        $testo = [];

        foreach ($copy === null ? $righe : array_slice($righe, $copy + 1) as $riga) {
            // Dopo il copy, un altro titolo di primo livello è un'altra parte
            // della scheda. I sottotitoli del testo partono dal secondo.
            if (preg_match(self::INTERNAL, $riga) === 1 || ($copy !== null && preg_match('/^#\s/u', $riga) === 1)) {
                break;
            }

            if (preg_match('/^#\s*versione \d+\s*$/iu', $riga) !== 1) {
                $testo[] = $riga;
            }
        }

        return trim(implode("\n", $testo));
    }
}
