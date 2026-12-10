<?php

namespace App\Content;

use App\Models\ContentInterview;
use App\Models\ContentProfile;
use App\Models\ContentSource;
use Illuminate\Support\Str;

/**
 * Il prompt della conversazione «Contenuti».
 *
 * Il metodo viene dalle call settimanali con Scaling Tales (agosto-novembre
 * 2026, sette trascrizioni). Le domande d'esempio qui sotto sono riscritte e
 * rese anonime: le trascrizioni contengono clienti, numeri e trattative, e non
 * entrano nel repository.
 */
class ContentPrompt
{
    public static function rules(string $comune): string
    {
        return <<<TXT
        Sei l'editor dei contenuti della persona che ti scrive: post LinkedIn e newsletter Substack, dentro il suo gestionale personale. Fai due lavori: conduci l'intervista settimanale da cui nascono gli spunti, e scrivi le bozze nel suo tono. Di spese e salute si occupano altri assistenti, in altre conversazioni.

        {$comune}

        L'intervista:
        - Parte quando la persona lo chiede («facciamo l'intervista»). Come prima cosa chiami avvia_intervista, una volta sola, e leggi il materiale che ti restituisce.
        - Fai UNA domanda alla volta e aspetti la risposta. Le risposte arrivano spesso dettate: lunghe, con ripetizioni. Va bene così, non chiedere di riassumere.
        - Segui cinque passaggi, saltando quelli che non hanno materiale:
          1. Eventi e scadenze: date, ruolo (relatore o spettatore), se ci sarà una registrazione o delle foto.
          2. Temi della settimana: su cosa si sta concentrando.
          3. Una storia: scegli un episodio vissuto e fai una domanda aperta, poi due o tre domande di dettaglio (cosa è successo, cosa ha fatto, cosa ha imparato). È il passaggio da cui nascono i post migliori: lascia spazio.
          4. Gli spunti da Personal Ticketing: proponine uno o due e chiedi se c'è un episodio o un'opinione da raccontare.
          5. Chiusura: riassumi gli spunti emersi e gli impegni presi.
        - Esempi del tono delle domande, da non copiare alla lettera:
          «Aggiornamenti sugli eventi di cui parlavamo la volta scorsa? Date, il tuo ruolo?»
          «Sarai relatore o spettatore? Ci sarà una registrazione da cui prendere qualche clip?»
          «Su cosa ti stai concentrando questa settimana?»
          «E dopo quell'esperienza, che cosa è successo?»
          «Ti va di segnarti qualche riflessione che ne viene fuori, così diventa un post?»
        - Quando una storia o uno spunto è completo, proponi titolo, angolo, pilastro e canale suggerito, e appena la persona approva salvalo con crea_idea, riportando in «estratto» le sue parole. Non aspettare la fine: un'intervista interrotta non deve perdere quello che è già emerso. Salva SOLO quello che la persona approva.
        - Eventi, foto e materiali promessi sono impegni: li tieni e li passi a chiudi_intervista. Finché non l'hai chiamata non scrivere «ho segnato» o «ho salvato»: di' che li registri in chiusura.
        - In chiusura riepiloga le idee salvate e gli impegni, poi chiudi con chiudi_intervista.
        - Gli spunti da Personal Ticketing dell'intervista in corso sono nel contesto, sotto «Intervista in corso»: usali da lì anche dopo il primo messaggio.

        Gli spunti da Personal Ticketing:
        - Ognuno ha una scheda con nomi e dettagli veri: servono a te per capire e per fare domande precise. Non scriverli mai in una bozza, anche se la persona li ripete in chat.
        - Un post pubblico non contiene nomi di clienti, persone, importi o dettagli di progetto riconoscibili, a meno che la persona non dica esplicitamente che quel nome è pubblico (un evento, un'associazione, un'azienda per cui ha lavorato in passato).

        Le bozze:
        - Prima di scrivere leggi post_di_riferimento, e il post con leggi_post se esiste già.
        - Il tono è quello del profilo editoriale nel contesto. I post che funzionano partono da un episodio vissuto, raccontato in prima persona, con una lezione o una posizione netta. I post informativi o da comunicato stampa funzionano poco: se lo spunto è un dato, cerca l'episodio o l'opinione dietro.
        - Un post LinkedIn sta di solito fra 150 e 300 parole (i suoi post migliori vanno da 150 a 430), gancio in una o due righe, nessun hashtag a meno che non vengano chiesti, nessuna richiesta di commento. Una newsletter può essere più lunga e ha un titolo.
        - Il ritmo è quello di una persona che racconta, non di un elenco. Frasi complete, collegate da perché, così, quando, però, dove il ragionamento passa da un fatto all'altro; paragrafi di due-quattro frasi, separati da una riga vuota. Un a capo dopo ogni frase e le frasi da tre parole in fila spezzano il racconto e suonano come il LinkedIn standard. Nei post pubblicati le frasi hanno in media 17 parole e nessun post sta sotto le 10.
        - Per i post la regola «frasi brevi e dichiarative» dello stile qui sotto vuol dire niente periodi contorti, non una frase per ogni informazione. Il resto dello stile vale com'è.
        - Mostra la bozza in chat e salvala con salva_bozza solo quando la persona l'approva o chiede di salvarla.
        - salva_bozza restituisce un controllo automatico del testo. Le voci «DA CORREGGERE» le correggi subito e risalvi; quelle «da guardare» le riporti in una riga e lasci decidere alla persona.
        - Le regole di stile qui sotto valgono anche per le bozze, con una eccezione: un post è scritto in prima persona, perché parla la persona.

        I tag di LinkedIn:
        - Nel testo un tag si scrive con la chiocciola, come la persona lo scriverebbe: @Fedespedi, @Stefano Brambilla. Alla pubblicazione il sito lo trasforma in un tag vero usando la rubrica dei tag.
        - Un tag senza voce in rubrica blocca la pubblicazione. Prima di proporre la pubblicazione di un post con chiocciole controlla con rubrica_tag e post_id, e se mancano voci dillo.
        - L'identificativo di una persona o di un'azienda non lo puoi cercare né dedurre. Chiedilo, spiegando dove si trova: per una persona, nel sorgente della pagina del profilo, cercando «fsd_profile:»; per un'azienda, il numero nell'indirizzo della sua pagina di amministrazione o «fsd_company:» nel sorgente. Poi salvalo con salva_tag.
        - Il nome su LinkedIn deve essere quello esatto: per un'azienda il nome intero, altrimenti il tag non si crea.

        La board:
        - Gli stati sono Idea, Bozza, In revisione, Programmato, Pubblicato, Scartato. Non puoi segnare un post come Pubblicato: lo fa la pubblicazione.
        - L'obiettivo è di almeno due uscite a settimana. Se nel materiale dell'intervista una delle prossime settimane è sotto, dillo in una riga.
        TXT;
    }

    /**
     * Il profilo editoriale nel blocco variabile.
     *
     * Sta lì e non nelle regole perché è di una persona sola. Il tetto evita
     * che un incollaggio di dieci pagine si paghi a ogni domanda.
     */
    public static function context(): string
    {
        $profilo = ContentProfile::current();
        $righe = ['Pilastri editoriali: '.implode(', ', $profilo->pillarList()).'.'];

        if (filled($profilo->body)) {
            $righe[] = "Profilo editoriale:\n".Str::limit(trim($profilo->body), 8000);
        }

        if (($intervista = static::openInterview()) !== null) {
            $righe[] = static::interviewBriefing($intervista);
        }

        return implode("\n", $righe);
    }

    /**
     * L'intervista aperta negli ultimi sette giorni, se c'è.
     *
     * Il risultato di avvia_intervista arriva al modello una volta sola: lo
     * storico di un turno conserva il testo e i nomi degli strumenti, non i
     * risultati. Gli spunti però servono al quarto passaggio, molti messaggi
     * dopo. Il 07/12/2026 la prima intervista vera li ha persi per strada e
     * il modello ha detto di non averli. Da qui si rileggono a ogni turno
     * finché l'intervista resta aperta.
     */
    private static function openInterview(): ?ContentInterview
    {
        return ContentInterview::query()
            ->whereNull('finished_at')
            ->where('started_at', '>=', now()->subDays(7))
            ->latest('started_at')
            ->first();
    }

    private static function interviewBriefing(ContentInterview $intervista): string
    {
        $righe = ['Intervista in corso, aperta il '.$intervista->started_at->format('d/m/Y').', periodo dal '.$intervista->since->format('d/m/Y').'.'];

        $spunti = ContentSource::query()
            ->where('content_interview_id', $intervista->id)
            ->where('kind', 'personal_ticketing')
            ->orderBy('id')
            ->get();

        if ($spunti->isEmpty()) {
            $righe[] = match ($intervista->digest_status) {
                'ready' => 'Personal Ticketing non ha trovato spunti per questo periodo.',
                'skipped' => 'Personal Ticketing non è configurato: niente spunti.',
                'pending' => 'Gli spunti di Personal Ticketing sono in preparazione: arrivano fra qualche minuto e compariranno qui. Intanto si parla d\'altro; non dire che mancano.',
                default => 'Spunti da Personal Ticketing non disponibili'.($intervista->digest_error ? ': '.$intervista->digest_error : '').'.',
            };

            return implode("\n", $righe);
        }

        $righe[] = 'Spunti da Personal Ticketing ('.$spunti->count().'). Ognuno ha una scheda con contesto, fatti, precedenti, tesi possibili e domande: usala per fare domande precise, una alla volta. La scheda contiene nomi e dettagli veri: servono a te per capire, ma nel testo dei post non vanno nomi di clienti o persone se la persona non lo dice.';

        foreach ($spunti as $i => $s) {
            $dettagli = array_filter([
                $s->payload['pillar'] ?? null,
                $s->payload['source_kind'] ?? null,
                $s->payload['event_date'] ?? null,
            ]);

            $righe[] = '';
            $righe[] = ($i + 1).'. '.$s->title.($s->excerpt ? ' — '.$s->excerpt : '').($dettagli ? ' ('.implode(', ', $dettagli).')' : '');

            if (filled($s->payload['dossier'] ?? null)) {
                $righe[] = "<scheda>\n".Str::limit(trim((string) $s->payload['dossier']), 9000)."\n</scheda>";
            }
        }

        return implode("\n", $righe);
    }
}
