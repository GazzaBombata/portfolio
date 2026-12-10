<?php

namespace App\Content;

use App\Models\ContentPost;

/**
 * I controlli meccanici su una bozza, prima che la legga una persona.
 *
 * Non giudicano se un post è buono: contano. Lunghezza, ritmo, gancio, richieste di
 * commento, parole e trattini che stile-testi.md vieta, emoji, hashtag, link,
 * numeri senza fonte. Un controllo che si conta non si discute, e libera la
 * rilettura per quello che una macchina non vede.
 *
 * Due livelli. «error» è una regola che non si rompe (un trattino lungo, una
 * richiesta di commento). «warning» chiede uno sguardo: un post di 400 parole
 * può andare bene, ma conviene saperlo.
 */
class PostCheck
{
    /** @return array<int, array{level: string, message: string}> */
    public static function run(string $testo, ?ContentPost $post = null): array
    {
        $cfg = config('content.checks');
        $testo = trim($testo);
        $esiti = [];
        $add = function (string $level, string $message) use (&$esiti): void {
            $esiti[] = ['level' => $level, 'message' => $message];
        };

        if ($testo === '') {
            return [['level' => 'error', 'message' => 'Il testo è vuoto.']];
        }

        $parole = self::words($testo);
        if ($parole < $cfg['words_min'] || $parole > $cfg['words_max']) {
            $add('warning', "{$parole} parole: i post pubblicati finora stanno di solito fra {$cfg['words_min']} e {$cfg['words_max']}.");
        }

        $frasi = self::sentenceLengths($testo);
        if (count($frasi) >= $cfg['sentences_min_count']) {
            $media = array_sum($frasi) / count($frasi);
            if ($media < $cfg['sentence_words_min']) {
                $add('warning', 'Le frasi hanno in media '.number_format($media, 1, ',', '').' parole: nei post pubblicati la mediana è 17 e nessuno scende sotto '.$cfg['sentence_words_min'].'. Il testo suona spezzato: unire le frasi che fanno parte dello stesso ragionamento.');
            }
        }

        $gancio = preg_split('/\R/', (string) (preg_split('/\R\s*\R/', $testo)[0] ?? ''));
        if (count($gancio) > $cfg['hook_lines_max']) {
            $add('warning', 'Il gancio occupa '.count($gancio).' righe: nell\'anteprima di LinkedIn se ne leggono due prima di «altro».');
        }

        $minuscolo = mb_strtolower($testo);

        $cta = array_values(array_filter($cfg['forbidden'], fn (string $f): bool => str_contains($minuscolo, $f)));
        if ($cta !== []) {
            $add('error', 'Il testo chiede di commentare ('.implode(', ', $cta).'). Il post deve reggersi da solo.');
        }

        $ai = array_values(array_filter($cfg['ai_words'], fn (string $w): bool => preg_match('/(?<!\p{L})'.preg_quote($w, '/').'(?!\p{L})/u', $minuscolo) === 1));
        if ($ai !== []) {
            $add('warning', 'Parole da evitare secondo lo stile dei testi: '.implode(', ', $ai).'.');
        }

        if (($trattini = substr_count($testo, '—')) > 0) {
            $add('error', ($trattini === 1 ? '1 trattino lungo' : "{$trattini} trattini lunghi").' (—): lo stile dei testi non li usa.');
        }

        if (preg_match('/\b[Nn]on (?:è|e\'|si tratta di) [^.!?\n]{1,60}(?:, (?:ma|è)\b|\. [ÈE]\b)/u', $testo)) {
            $add('warning', 'C\'è una contrapposizione del tipo «non è X, è Y»: dire direttamente Y.');
        }

        $emoji = preg_match_all('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $testo);
        if ($emoji > $cfg['emoji_max']) {
            $add('warning', "{$emoji} emoji, oltre il massimo di {$cfg['emoji_max']}.");
        }

        $hashtag = preg_match_all('/(?<![\p{L}\p{N}&])#[\p{L}\p{N}_]+/u', $testo);
        if ($hashtag > $cfg['hashtag_max']) {
            $add('warning', "{$hashtag} hashtag, oltre il massimo di {$cfg['hashtag_max']}.");
        }

        $tag = Mentions::render($testo);
        if ($tag['missing'] !== []) {
            $add('warning', 'Tag senza voce nella rubrica: '.implode(', ', $tag['missing']).'. Finché mancano, la pubblicazione su LinkedIn si ferma.');
        }

        if (preg_match('#https?://|www\.#i', $testo)) {
            $add('warning', 'Il testo contiene un link. LinkedIn tende a mostrare meno i post con link esterni: valutare se spostarlo nel primo commento.');
        }

        // Anni, elenchi numerati e orari non sono dati da verificare.
        $senzaElenchi = preg_replace('/^\s*\d+[.)\/]\s/mu', '', $testo) ?? $testo;
        $numeri = preg_match_all('/(?<![\p{L}\d\/:])(?!(?:19|20)\d{2}\b)\d[\d.,]*\s?%?/u', $senzaElenchi);
        if ($numeri > 0 && $post !== null && ! $post->sources()->exists()) {
            $add('warning', "Il testo contiene {$numeri} numer".($numeri === 1 ? 'o' : 'i').' e il post non ha fonti: verificare che siano dati propri o aggiungere la fonte.');
        }

        return $esiti;
    }

    /** Il riassunto per l'assistente e per le notifiche. */
    public static function summary(string $testo, ?ContentPost $post = null): string
    {
        $esiti = self::run($testo, $post);

        if ($esiti === []) {
            return 'Controllo del testo: nessun problema ('.self::words($testo).' parole).';
        }

        return "Controllo del testo:\n".collect($esiti)
            ->map(fn (array $e): string => '- '.($e['level'] === 'error' ? 'DA CORREGGERE' : 'da guardare').': '.$e['message'])
            ->implode("\n");
    }

    /**
     * Le parole di ogni frase. Anche un a capo chiude una frase: una riga
     * senza punto, come la voce di un elenco, si legge da sola. I link non
     * contano, perché sono una parola lunga che nessuno legge.
     *
     * @return array<int, int>
     */
    public static function sentenceLengths(string $testo): array
    {
        $testo = preg_replace('#https?://\S+|www\.\S+#i', '', $testo) ?? $testo;
        $frasi = preg_split('/(?<=[.!?])\s+|\R+/u', $testo, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter(array_map(self::words(...), $frasi)));
    }

    public static function words(string $testo): int
    {
        return count(preg_split('/[^\p{L}\p{N}\']+/u', $testo, -1, PREG_SPLIT_NO_EMPTY));
    }
}
