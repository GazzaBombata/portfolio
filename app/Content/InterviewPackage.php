<?php

namespace App\Content;

use App\Ai\WritingStyle;
use App\Models\ContentInterview;
use App\Models\ContentPost;
use App\Models\ContentProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Il pacchetto per fare l'intervista in un'altra chat (ChatGPT, claude.ai).
 *
 * Dal 09/12/2026, decisione di Giorgio: l'intervista con le schede di
 * Personal Ticketing costa qualche dollaro a settimana a token, mentre gli
 * abbonamenti a forfait ce li ha già. Il pacchetto contiene tutto quello che
 * l'assistente del sito avrebbe nel prompt e negli strumenti, e chiude con il
 * formato del file da riportare indietro (InterviewImport).
 *
 * È Markdown e non PDF: le chat lo leggono senza perdere elenchi e tabelle.
 * Le schede ci vanno intere, con i nomi veri: lo ha deciso lui sapendo che
 * escono dal sito.
 */
final class InterviewPackage
{
    public const FORMAT = 'intervista-contenuti/1';

    /** Quanti post pubblicati entrano per intero, come riferimento di tono. */
    private const RECENT_PUBLISHED = 12;

    public static function filename(ContentInterview $intervista): string
    {
        return 'intervista-'.$intervista->started_at->format('Y-m-d').'-'.$intervista->id.'.md';
    }

    public static function markdown(ContentInterview $intervista): string
    {
        $profilo = ContentProfile::current();
        $parti = [];

        $parti[] = '# Intervista settimanale sui contenuti del '.$intervista->started_at->format('d/m/Y');
        $parti[] = 'Intervista numero '.$intervista->id.'. Periodo considerato: dal '.$intervista->since->format('d/m/Y').' a oggi.';
        $parti[] = self::instructions($profilo);
        $parti[] = self::profile($profilo);
        $parti[] = self::board();
        $parti[] = self::recentPosts();
        $parti[] = self::commitments($intervista);
        $parti[] = self::ideas($intervista);
        $parti[] = self::returnFormat($intervista, $profilo);

        return implode("\n\n", array_filter($parti))."\n";
    }

    private static function instructions(ContentProfile $profilo): string
    {
        $obiettivo = $profilo->weekly_target;

        return <<<MD
        ## Istruzioni per l'assistente

        Sei l'editor dei contenuti della persona che ti ha caricato questo file: post LinkedIn e newsletter Substack. Fai due lavori: conduci l'intervista settimanale da cui nascono gli spunti, e scrivi le bozze nel suo tono. In questo file trovi il profilo editoriale, la board dei post, i post pubblicati di recente, gli impegni lasciati aperti e gli spunti della settimana preparati da Personal Ticketing. Non hai accesso a nient'altro: se ti serve un'informazione, chiedila.

        ### Come si conduce l'intervista

        - Fai UNA domanda alla volta e aspetta la risposta. Le risposte arrivano spesso dettate: lunghe, con ripetizioni. Va bene così, non chiedere di riassumere.
        - Segui cinque passaggi, saltando quelli che non hanno materiale:
          1. Eventi e scadenze: date, ruolo (relatore o spettatore), se ci sarà una registrazione o delle foto.
          2. Temi della settimana: su cosa si sta concentrando.
          3. Una storia: scegli un episodio vissuto e fai una domanda aperta, poi due o tre domande di dettaglio (cosa è successo, cosa ha fatto, cosa ha imparato). È il passaggio da cui nascono i post migliori: lascia spazio.
          4. Gli spunti da Personal Ticketing: proponine uno o due e chiedi se c'è un episodio o un'opinione da raccontare. Usa la scheda per fare domande precise.
          5. Chiusura: riepiloga le idee approvate, i post da aggiornare e gli impegni presi, poi produci il file di ritorno.
        - Esempi del tono delle domande, da non copiare alla lettera: «Aggiornamenti sugli eventi di cui parlavamo la volta scorsa? Date, il tuo ruolo?», «Su cosa ti stai concentrando questa settimana?», «E dopo quell'esperienza, che cosa è successo?».
        - Quando una storia o uno spunto è completo, proponi titolo, angolo, pilastro e canale. Tieni nel file di ritorno SOLO le idee che la persona approva, con le sue parole in «estratto».
        - Eventi, foto e materiali promessi sono impegni: vanno nel file di ritorno.
        - L'obiettivo è di almeno {$obiettivo} uscite a settimana. Se nella board una delle prossime settimane è sotto, dillo in una riga.

        ### Riservatezza

        - Le schede degli spunti contengono nomi e dettagli veri di clienti e progetti. Servono a te per capire e per fare domande precise.
        - Un post pubblico non contiene nomi di clienti, persone, importi o dettagli di progetto riconoscibili, a meno che la persona non dica esplicitamente che quel nome è pubblico (un evento, un'associazione, un'azienda per cui ha lavorato in passato). Vale anche se li ripete in chat.

        ### Le bozze

        - Il tono è quello del profilo editoriale e dei post pubblicati qui sotto. I post che funzionano partono da un episodio vissuto, raccontato in prima persona, con una lezione o una posizione netta. I post informativi o da comunicato stampa funzionano poco: se lo spunto è un dato, cerca l'episodio o l'opinione dietro.
        - Un post LinkedIn sta di solito fra 150 e 300 parole (i migliori vanno da 150 a 430), gancio in una o due righe. Niente hashtag a meno che non vengano chiesti, niente richiesta di commento, niente trattino lungo (—). Una newsletter può essere più lunga e ha un titolo.
        - Il ritmo è quello di una persona che racconta, non di un elenco. Frasi complete, collegate da perché, così, quando, però, dove il ragionamento passa da un fatto all'altro; paragrafi di due-quattro frasi, separati da una riga vuota. Un a capo dopo ogni frase e le frasi da tre parole in fila spezzano il racconto e suonano come il LinkedIn standard. Nei post pubblicati le frasi hanno in media 17 parole e nessun post sta sotto le 10.
        - Per i post la regola «frasi brevi e dichiarative» dello stile qui sotto vuol dire niente periodi contorti, non una frase per ogni informazione. Il resto dello stile vale com'è.
        - Mostra la bozza in chat. Va nel file di ritorno solo quando la persona l'approva.
        - Le regole di stile qui sotto valgono anche per le bozze, con una eccezione: un post è scritto in prima persona, perché parla la persona.

        ### La board

        Gli stati sono: `idea` (Idea), `draft` (Bozza), `review` (In revisione), `scheduled` (Programmato), `published` (Pubblicato), `discarded` (Scartato). Non puoi segnare un post come Pubblicato: lo fa la pubblicazione, con il link. Un post Programmato ha sempre una data prevista.

        ### Stile di scrittura

        MD."\n\n".trim(WritingStyle::block());
    }

    private static function profile(ContentProfile $profilo): string
    {
        $righe = ['## Profilo editoriale', '', 'Pilastri: '.implode(', ', $profilo->pillarList()).'.'];

        if (filled($profilo->body)) {
            $righe[] = '';
            $righe[] = trim($profilo->body);
        }

        return implode("\n", $righe);
    }

    private static function board(): string
    {
        $righe = ['## Board: post in lavorazione', ''];

        $posts = ContentPost::query()
            ->with('channels')
            ->whereIn('status', [PostStatus::Idea, PostStatus::Draft, PostStatus::Review, PostStatus::Scheduled])
            ->orderByRaw('planned_for is null, planned_for')
            ->latest('id')
            ->get();

        if ($posts->isEmpty()) {
            return implode("\n", [...$righe, 'Nessun post in lavorazione.']);
        }

        foreach ($posts as $p) {
            $righe[] = "### Post {$p->id}: {$p->title}";
            $righe[] = '- Stato: `'.$p->status->value.'` ('.$p->status->label().')';
            $righe[] = '- Data prevista: '.($p->planned_for?->format('Y-m-d H:i') ?? 'nessuna');

            if (filled($p->pillar)) {
                $righe[] = '- Pilastro: '.$p->pillar;
            }

            if ($p->channels->isNotEmpty()) {
                $righe[] = '- Canali: '.$p->channels->map(fn ($c): string => $c->channel->label())->implode(', ');
            }

            if (filled($p->notes)) {
                $righe[] = '- Note: '.trim($p->notes);
            }

            if (filled($p->body)) {
                $righe[] = '';
                $righe[] = self::quoted($p->body);
            }

            $righe[] = '';
        }

        $righe[] = '### Uscite per settimana';
        for ($i = 0; $i < 3; $i++) {
            $inizio = CarbonImmutable::now()->startOfWeek()->addWeeks($i);
            $n = ContentPost::query()
                ->whereIn('status', [PostStatus::Scheduled, PostStatus::Published])
                ->whereBetween('planned_for', [$inizio, $inizio->endOfWeek()])
                ->count();
            $righe[] = '- Settimana dal '.$inizio->format('d/m').": {$n}";
        }

        return implode("\n", $righe);
    }

    private static function recentPosts(): string
    {
        /** @var Collection<int, ContentPost> $posts */
        $posts = ContentPost::query()
            ->with('metrics')
            ->published()
            ->whereNotNull('body')
            ->latest('published_at')
            ->limit(self::RECENT_PUBLISHED)
            ->get();

        if ($posts->isEmpty()) {
            return '';
        }

        $righe = ['## Post pubblicati di recente', '', 'Servono come riferimento di tono e per non ripetere argomenti già trattati.', ''];

        foreach ($posts as $p) {
            $impressioni = $p->latestImpressions();
            $righe[] = '### '.$p->title;
            $righe[] = 'Pubblicato il '.($p->published_at?->format('d/m/Y') ?? 'data non nota')
                .($impressioni !== null ? ' · '.number_format($impressioni, 0, ',', '.').' impressioni' : '')
                .($p->is_reference ? ' · post di riferimento' : '');
            $righe[] = '';
            $righe[] = self::quoted($p->body);
            $righe[] = '';
        }

        return implode("\n", $righe);
    }

    private static function commitments(ContentInterview $intervista): string
    {
        $precedente = ContentInterview::query()
            ->whereNotNull('finished_at')
            ->where('id', '<>', $intervista->id)
            ->latest('started_at')
            ->first();

        $impegni = $precedente?->commitments ?? [];
        $righe = ['## Impegni aperti dall\'intervista precedente', ''];

        if ($impegni === []) {
            $righe[] = 'Nessuno.';
        }

        foreach ($impegni as $impegno) {
            $righe[] = '- '.$impegno;
        }

        return implode("\n", $righe);
    }

    private static function ideas(ContentInterview $intervista): string
    {
        $righe = ['## Spunti da Personal Ticketing', ''];

        $spunti = $intervista->sources()->where('kind', 'personal_ticketing')->orderBy('id')->get();

        if ($spunti->isEmpty()) {
            $righe[] = match ($intervista->digest_status) {
                'ready' => 'Personal Ticketing non ha trovato spunti per questo periodo.',
                'pending' => 'Gli spunti erano ancora in preparazione quando il file è stato scaricato. Si prosegue senza.',
                'failed' => 'Spunti non disponibili'.($intervista->digest_error ? ': '.$intervista->digest_error : '').'.',
                default => 'Personal Ticketing non è configurato: niente spunti.',
            };

            return implode("\n", $righe);
        }

        $righe[] = 'Ogni spunto ha un numero di fonte: se un\'idea approvata nasce da uno spunto, riportalo in «fonte_id».';

        foreach ($spunti as $s) {
            $dettagli = array_filter([
                $s->payload['pillar'] ?? null,
                match ($s->payload['source_kind'] ?? null) {
                    'meeting' => 'riunione',
                    'email' => 'email',
                    'event' => 'evento',
                    default => null,
                },
                $s->payload['event_date'] ?? null,
            ]);

            $righe[] = '';
            $righe[] = "### Fonte {$s->id}: {$s->title}";

            if ($dettagli !== []) {
                $righe[] = implode(' · ', $dettagli);
            }

            if (filled($s->excerpt)) {
                $righe[] = '';
                $righe[] = 'Angolo: '.$s->excerpt;
            }

            if (filled($s->payload['dossier'] ?? null)) {
                $righe[] = '';
                $righe[] = trim((string) $s->payload['dossier']);
            }
        }

        return implode("\n", $righe);
    }

    private static function returnFormat(ContentInterview $intervista, ContentProfile $profilo): string
    {
        $canali = collect(Channel::cases())->map(fn (Channel $c): string => "`{$c->value}` ({$c->label()})")->implode(', ');
        $pilastri = implode(', ', $profilo->pillarList());
        $format = self::FORMAT;

        return <<<MD
        ## Il file di ritorno

        Alla fine dell'intervista, quando la persona conferma il riepilogo, crea un file `intervista-{$intervista->id}.json` da scaricare. Se non puoi creare file, scrivi il contenuto in un unico blocco di codice `json`, senza altro testo dentro il blocco. Il file viene importato nel sito, che mostra un'anteprima prima di salvare.

        Regole:
        - `intervista_id` è sempre {$intervista->id}.
        - `idee` contiene solo le idee nuove approvate. `bozza` va compilato solo se la persona ha approvato un testo completo: in quel caso il post entra come Bozza invece che come Idea.
        - `post` contiene solo i post della board da cambiare, con il loro numero (`post_id`). Metti solo i campi che cambiano; `testo` sostituisce il testo del post.
        - Stati ammessi in `stato`: `idea`, `draft`, `review`, `scheduled`, `discarded`. `published` non è ammesso. Per `scheduled` serve `data_prevista`, se il post non ce l'ha già.
        - Date nel formato `AAAA-MM-GG HH:MM`.
        - Canali ammessi: {$canali}.
        - Pilastri: {$pilastri}.
        - Usa `null` o ometti i campi che non servono. Non inventare numeri di post o di fonte.

        ```json
        {
          "formato": "{$format}",
          "intervista_id": {$intervista->id},
          "riassunto": "Due o tre frasi su cosa è emerso.",
          "impegni": ["Mandare le foto dell'evento del 12/12"],
          "idee": [
            {
              "titolo": "Titolo di lavoro",
              "angolo": "La tesi o l'episodio, in due o tre frasi",
              "pilastro": "Uno dei pilastri",
              "canale": "linkedin_post",
              "estratto": "Le parole della persona da cui nasce l'idea",
              "fonte_id": null,
              "bozza": null
            }
          ],
          "post": [
            {
              "post_id": 123,
              "stato": "scheduled",
              "data_prevista": "2026-12-15 08:30",
              "titolo": null,
              "pilastro": null,
              "note": null,
              "testo": null
            }
          ]
        }
        ```
        MD;
    }

    /** Un testo come citazione Markdown, così i suoi titoli non spezzano quelli del file. */
    private static function quoted(string $testo): string
    {
        return collect(preg_split('/\R/u', trim($testo)) ?: [])
            ->map(fn (string $riga): string => rtrim('> '.$riga))
            ->implode("\n");
    }
}
