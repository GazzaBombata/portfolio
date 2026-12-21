<?php

namespace App\Assistant;

use Anthropic\Client;
use App\Ai\Budget;
use App\Ai\Pricing;
use App\Content\ContentPrompt;
use App\Health\Energy;
use App\Health\Gaps;
use App\Models\AssistantMessage;
use App\Models\BodyMetric;
use App\Models\Category;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Un turno dell'assistente: costruisce il prompt fidato e il set di strumenti,
 * poi chiama il modello, esegue quello che chiede e gli ripassa i risultati,
 * finché non produce una risposta. Limitato nel numero di giri per non spendere
 * all'infinito su una richiesta che non converge.
 */
class Runner
{
    /** Tetto ai giri di strumenti per turno. */
    private const MAX_ROUNDS = 6;

    /**
     * Cosa gli si chiede quando i giri sono finiti.
     *
     * Arriva come messaggio dell'utente e non come istruzione di sistema
     * perché è l'ultima cosa che legge, e da lì risponde. Le tre richieste
     * sono in ordine di utilità: prima cosa hai trovato, poi cosa manca, poi
     * il permesso — un «vado avanti?» senza il resoconto davanti è la domanda
     * a cui nessuno sa rispondere.
     */
    private const CHIUSURA = <<<'TXT'
    Non hai altri passaggi disponibili e NON puoi cercare altro adesso.

    Scrivi ORA quello che hai raccolto finora, per esteso e in modo utilizzabile: non elencare gli strumenti che hai usato, riporta quello che hai TROVATO, con i numeri che hai già letto. Se hai registrato o modificato qualcosa, dillo: resta scritto.

    Poi di' apertamente cosa non sei riuscito a controllare. Se per rispondere davvero mancano ancora dei passaggi, chiudi chiedendo se vuole che tu continui, dicendo con precisione da dove riprenderesti.

    Non inventare quello che avresti trovato: parla solo di quello che gli strumenti ti hanno già risposto. Se non hai trovato niente di utile, dillo invece di riempire.
    TXT;

    /**
     * L'assistente che dice, in prima persona, di aver appena registrato o
     * cambiato qualcosa.
     *
     * Volutamente stretta: una versione più larga segnalava anche le risposte
     * che si limitavano a DESCRIVERE ("hai dormito sette ore"), e un avviso che
     * grida al lupo su una risposta onesta insegna a saltarlo.
     */
    private const NEGATED_WRITE = '/\bnon\s+(?:ancora\s+)?(?:l\'|le |li |ti )?ho\s+(?:ancora\s+)?\p{L}+/iu';

    private const CLAIMS_A_WRITE = '/\b(?:l\'|le |li |ti )?ho\s+(?:registrat|segnat|salvat|aggiornat|classificat|inserit|messo)|\becco\s+fatto\b|^\s*fatto\s*[!:.]/iu';

    /**
     * Come presentare quello che ha la forma di una tabella.
     *
     * Sta in coda al blocco statico, quindi in cache con il resto delle regole.
     * La chat disegna il markdown (`ChatMarkdown`) e mette un «Copia» su ogni
     * tabella e ogni blocco: senza questa riga il modello elenca cinque giorni di
     * pasti in un paragrafo, e su un telefono non si confrontano.
     */
    private const FORMATO = <<<'TXT'
    Formato delle risposte: quando i dati hanno le stesse colonne per ogni riga (giorni con calorie e passi, movimenti con data e importo, un confronto fra settimane o categorie), mettili in una tabella markdown con una riga di intestazione. Tieni le tabelle strette: poche colonne, valori brevi, perché si leggono anche dal telefono. Quando prepari un testo da incollare altrove (un messaggio da mandare a qualcuno, una nota per il nutrizionista), mettilo da solo in un blocco ```text, che ha il suo pulsante «Copia». Per il resto scrivi in prosa breve, senza titoli.
    TXT;

    /**
     * Il testo già uscito in tutti i giri del turno, cioè quello che chi guarda
     * ha già letto. Sta sull'oggetto perché lo scrive la funzione che riceve lo
     * stream e lo leggono sia il ciclo sia il resoconto.
     */
    private string $uscito = '';

    /** Il giro in corso non ha ancora scritto niente: serve ad andare a capo. */
    private bool $nuovoGiro = false;

    public function __construct(private readonly string $apiKey, private readonly string $model) {}

    /**
     * @param  (callable(): bool)|null  $shouldStop  chiamata fra un giro e
     *                                               l'altro: se torna true, il
     *                                               turno si chiude con quello
     *                                               che ha raccolto.
     * @param  string|null  $model  scelto dalla chat; se non arriva vale quello
     *                              di configurazione. Passa comunque da
     *                              `ensurePriced`, quindi un id arrivato dal
     *                              browser non può far spendere niente.
     * @param  TurnStream|null  $stream  dove versare il testo e gli strumenti
     *                                   mentre arrivano; è anche il punto in
     *                                   cui uno stop a metà giro si accorge di
     *                                   sé (`TurnStopped`).
     * @return array{content: string, steps: array<int, array{tool: string, summary: ?string}>, stopped?: bool}
     *
     * @throws TurnStopped se la riga smette di essere `pending` mentre il
     *                     modello scrive
     */
    public function run(string $question, Topic $topic = Topic::Finance, ?callable $shouldStop = null, ?string $model = null, ?TurnStream $stream = null): array
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('ANTHROPIC_API_KEY mancante: impostala per usare l\'assistente.');
        }

        $model = $model !== null && $model !== '' ? $model : $this->model;

        Pricing::ensurePriced($model);

        $client = new Client(apiKey: $this->apiKey);
        $registry = $this->tools($topic);
        $schemas = $this->schemas($registry);

        /*
         * Il prompt si compone una volta per turno e resta quello.
         *
         * Il blocco variabile dipende dai dati: dopo un pasto registrato
         * l'elenco dei buchi è un altro. Dai modelli 5.6 l'API rifiuta un
         * ragionamento rimandato con un prompt diverso da quello che l'ha
         * prodotto, quindi ricomporlo a ogni giro farebbe fallire il turno
         * subito dopo la prima scrittura. Cosa è cambiato lo dicono i risultati
         * degli strumenti.
         */
        $system = $this->systemBlocks($topic);
        /*
         * «Sì, continua» riparte da dove si era rimasti.
         *
         * Senza, un turno finito contro il tetto e approvato rifà tutte le
         * ricerche da capo — le stesse che avevano già esaurito sei giri —
         * e sbatte contro il tetto una seconda volta. Gli appunti hanno i
         * risultati degli strumenti, che dalla tabella non si recuperano.
         */
        $ripresa = ResumeNotes::soundsLikeYes($question) ? ResumeNotes::take($topic) : null;

        if ($ripresa === null) {
            // Una domanda nuova archivia la ricerca vecchia: riprenderla dopo
            // vorrebbe dire rispondere a qualcosa che non è stato chiesto.
            ResumeNotes::forget($topic);
        }

        $messages = $ripresa === null
            ? $this->history($question, $topic)
            : [...$ripresa['messages'], ['role' => 'user', 'content' => $question]];

        $steps = $ripresa['steps'] ?? [];
        $riprese = $ripresa['riprese'] ?? 0;

        /*
         * Se il turno viene fermato, il testo già uscito è quello che resta a
         * schermo, e va guardato da `checked()` come una risposta finita:
         * altrimenti «Ferma» diventa il modo di aggirare il controllo.
         */
        $this->uscito = '';

        $onText = function (string $frammento) use ($stream): void {
            // Un giro nuovo che riprende a scrivere va a capo: senza, «Guardo
            // ottobre.» e «A ottobre hai speso…» si incollano in una parola.
            if ($this->nuovoGiro && $this->uscito !== '' && $frammento !== '' && ! str_ends_with($this->uscito, "\n")) {
                $frammento = "\n\n".$frammento;
            }

            $this->nuovoGiro = false;
            $this->uscito .= $frammento;
            $stream?->token($frammento);
        };

        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            /*
             * Fermato da chi guarda.
             *
             * Il controllo sta qui e non dentro la chiamata perché è lì che il
             * turno è interrompibile senza lasciare le cose a metà: gli
             * strumenti di questo giro sono stati eseguiti fino in fondo, e
             * quello che hanno scritto resta scritto — dirlo è meglio che
             * fingere che il turno non sia mai esistito.
             */
            if ($shouldStop !== null && $shouldStop()) {
                // Quello che aveva già scritto resta: è quello che la persona
                // stava leggendo quando ha premuto.
                $content = trim($this->uscito) !== ''
                    ? $this->checked(trim($this->uscito), $steps, $registry)
                    : ($steps === []
                        ? 'Fermato prima di fare qualsiasi cosa.'
                        : 'Fermato. Quello che avevo già eseguito è stato fatto — lo vedi qui sopra.');

                return ['content' => $content, 'steps' => $steps, 'stopped' => true];
            }

            // Controllato a ogni giro e non solo all'inizio: un turno con
            // molti passaggi può sfondare il tetto da solo.
            Budget::guard();

            $this->nuovoGiro = true;

            try {
                $response = $this->call($client, $model, $system, $messages, $schemas, 8192, $onText, $stream === null ? null : fn (string $nome) => $stream->tool($nome));
            } catch (TurnStopped $stopped) {
                // Fermato mentre scriveva: le guardie valgono lo stesso, e
                // `$steps` e `$registry` sono qui, l'unico posto in cui ci sono.
                throw $stopped->withChecked(trim($this->uscito) !== '' ? $this->checked(trim($this->uscito), $steps, $registry) : null, $steps);
            }

            if ($response->stopReason === 'refusal') {
                return ['content' => 'Non me la sento di rispondere a questa richiesta.', 'steps' => $steps];
            }

            /*
             * Tagliata a metà dal limite di token: gli strumenti NON vengono
             * eseguiti. Gli argomenti di una chiamata sono generati come
             * output, quindi un troncamento può produrre una registrazione
             * incompleta — un pasto senza descrizione, un peso a metà — che poi
             * resta lì come se fosse un dato.
             */
            if ($response->stopReason === 'max_tokens') {
                return [
                    'content' => 'La risposta era troppo lunga ed è stata tagliata. Mi fermo per non salvare dati a metà: prova a chiedermi una cosa per volta.',
                    'steps' => $steps,
                ];
            }

            $testo = $response->text;
            $chiamate = $response->toolUses;

            if ($chiamate === []) {
                return ['content' => $this->checked(trim($testo), $steps, $registry), 'steps' => $steps];
            }

            $messages[] = ['role' => 'assistant', 'content' => $response->content];
            $risultati = [];

            foreach ($chiamate as $chiamata) {
                $tool = $registry[$chiamata['name']] ?? null;

                if ($tool === null) {
                    $esito = ToolResult::error('Strumento sconosciuto: '.$chiamata['name']);
                } else {
                    try {
                        $esito = $tool->run($chiamata['input']);
                    } catch (Throwable $e) {
                        $esito = ToolResult::error('Errore nello strumento: '.$e->getMessage());
                    }
                }

                $risultati[] = [
                    'type' => 'tool_result',
                    'toolUseID' => $chiamata['id'],
                    'content' => $esito->content,
                    'isError' => $esito->isError,
                ];

                $steps[] = ['tool' => $chiamata['name'], 'summary' => $esito->summary];
            }

            // I chip di questo giro prendono il loro esito.
            $stream?->steps($steps);

            /*
             * Un segnaposto di cache in coda ai risultati.
             *
             * Il giro successivo rispedisce TUTTO quello che c'è stato finora —
             * prompt, domanda, richieste di strumenti, risultati — e senza
             * questo lo ripagherebbe intero a ogni giro. Sui dati veri il
             * secondo giro rimandava tremila token già mandati un secondo
             * prima. Marcato l'ultimo blocco, quello che sta davanti si rilegge
             * a un decimo.
             *
             * Il segnaposto si sposta: Anthropic ne accetta pochi, e uno per
             * giro li esaurirebbe in un turno un po' lungo.
             */
            $risultati[count($risultati) - 1]['cacheControl'] = ['type' => 'ephemeral'];
            $messages = $this->withoutStaleBreakpoints($messages);

            $messages[] = ['role' => 'user', 'content' => $risultati];
        }

        $this->nuovoGiro = true;

        return $this->resoconto($client, $model, $topic, $system, $schemas, $messages, $steps, $registry, $riprese, $onText);
    }

    /**
     * Una chiamata al modello, in streaming.
     *
     * Il testo passa a `$onText` mentre arriva e il nome di uno strumento a
     * `$onToolStart` appena il modello lo apre, prima ancora che ne scriva gli
     * argomenti: è quello che fa vedere cosa sta facendo durante l'attesa.
     *
     * Il consumo si registra nel `finally`. Uno stop a metà esce da qui con
     * un'eccezione, e quel giro è già pagato ad Anthropic: senza, `Budget` non
     * lo vedrebbe, e il tetto mensile smetterebbe di contare la spesa fatta
     * premendo «Ferma». È lo stesso errore che Personal Ticketing ha corretto
     * il 21/08/2026 (`e044b13`).
     *
     * @param  array<int, array<string, mixed>>  $system
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  (callable(string): void)|null  $onText
     * @param  (callable(string): void)|null  $onToolStart
     */
    private function call(
        Client $client,
        string $model,
        array $system,
        array $messages,
        array $tools,
        int $maxTokens,
        ?callable $onText = null,
        ?callable $onToolStart = null,
        bool $soloTesto = false,
    ): object {
        $events = $client->messages->createStream(
            model: $model,
            maxTokens: $maxTokens,
            system: $system,
            messages: $messages,
            tools: $tools,
            toolChoice: $soloTesto ? ['type' => 'none'] : null,
        );

        $stato = ['blocks' => [], 'usage' => null, 'output' => 0, 'stopReason' => 'end_turn'];

        try {
            $this->assemble($events, $stato, $onText, $onToolStart);
        } finally {
            if ($stato['usage'] !== null) {
                Budget::record('assistente', $model, $this->usage($stato));
            }
        }

        return $this->turn($stato);
    }

    /**
     * Ricompone i blocchi della risposta dagli eventi dello stream.
     *
     * Lo stato passa per riferimento perché il chiamante ne ha bisogno anche
     * quando il ciclo si interrompe a metà: i token di input arrivano nel
     * primo evento, e sono la parte grossa del conto.
     *
     * Legge `type` e non le classi dell'SDK, così si prova con eventi finti:
     * la chiamata vera non si sostituisce, perché il servizio è `final`.
     *
     * @param  iterable<object>  $events
     * @param  array<string, mixed>  $stato
     * @param  (callable(string): void)|null  $onText
     * @param  (callable(string): void)|null  $onToolStart
     */
    private function assemble(iterable $events, array &$stato, ?callable $onText = null, ?callable $onToolStart = null): void
    {
        foreach ($events as $event) {
            switch ($event->type) {
                case 'message_start':
                    $stato['usage'] = $event->message->usage;
                    break;

                case 'content_block_start':
                    $block = $event->contentBlock;

                    $stato['blocks'][$event->index] = match ($block->type) {
                        'text' => ['type' => 'text', 'text' => ''],
                        // Il nome arriva PRIMA degli argomenti: si può dire
                        // quale strumento sta partendo mentre li scrive.
                        'tool_use' => ['type' => 'tool_use', 'id' => $block->id, 'name' => $block->name, 'json' => ''],
                        // Il ragionamento va rimandato tale e quale nel giro
                        // successivo, firma compresa, se no l'API rifiuta.
                        'thinking' => ['type' => 'thinking', 'thinking' => '', 'signature' => ''],
                        'redacted_thinking' => ['type' => 'redacted_thinking', 'data' => $block->data],
                        default => null,
                    };

                    if ($stato['blocks'][$event->index] === null) {
                        unset($stato['blocks'][$event->index]);
                    } elseif ($block->type === 'tool_use' && $onToolStart !== null) {
                        $onToolStart($block->name);
                    }
                    break;

                case 'content_block_delta':
                    $delta = $event->delta;
                    $i = $event->index;

                    if (! isset($stato['blocks'][$i])) {
                        break;
                    }

                    if ($delta->type === 'text_delta') {
                        $stato['blocks'][$i]['text'] .= $delta->text;

                        if ($onText !== null) {
                            $onText($delta->text);
                        }
                    } elseif ($delta->type === 'input_json_delta') {
                        $stato['blocks'][$i]['json'] .= $delta->partialJSON;
                    } elseif ($delta->type === 'thinking_delta') {
                        $stato['blocks'][$i]['thinking'] .= $delta->thinking;
                    } elseif ($delta->type === 'signature_delta') {
                        $stato['blocks'][$i]['signature'] .= $delta->signature;
                    }
                    break;

                case 'message_delta':
                    $stato['stopReason'] = $event->delta->stopReason ?? $stato['stopReason'];
                    $stato['output'] = (int) ($event->usage->outputTokens ?? 0);
                    break;
            }
        }
    }

    /**
     * Il consumo di una chiamata, rimesso insieme dai due eventi che lo portano.
     *
     * Su un giro interrotto `message_delta` non arriva, quindi l'output si
     * stima dal testo già ricevuto (circa quattro caratteri a token). Meglio
     * una riga approssimata che nessuna riga.
     *
     * @param  array<string, mixed>  $stato
     */
    private function usage(array $stato): object
    {
        $inizio = $stato['usage'];
        $output = $stato['output'];

        if ($output === 0) {
            $caratteri = 0;

            foreach ($stato['blocks'] as $blocco) {
                $caratteri += mb_strlen((string) ($blocco['text'] ?? $blocco['json'] ?? $blocco['thinking'] ?? ''));
            }

            $output = (int) ceil($caratteri / 4);
        }

        return (object) [
            'inputTokens' => (int) ($inizio->inputTokens ?? 0),
            'outputTokens' => $output,
            'cacheReadInputTokens' => (int) ($inizio->cacheReadInputTokens ?? 0),
            'cacheCreationInputTokens' => (int) ($inizio->cacheCreationInputTokens ?? 0),
        ];
    }

    /**
     * La risposta ricomposta, nella forma che serve al ciclo.
     *
     * Una chiamata a uno strumento i cui argomenti non sono arrivati interi
     * viene SCARTATA: mezzo JSON eseguirebbe lo strumento con argomenti
     * mancanti, e un pasto registrato da mezza istruzione resta lì come dato.
     *
     * @param  array<string, mixed>  $stato
     * @return object{content: array<int, array<string, mixed>>, text: string, toolUses: array<int, array{id: string, name: string, input: array<string, mixed>}>, stopReason: string}
     */
    private function turn(array $stato): object
    {
        $content = [];
        $chiamate = [];
        $testo = '';

        $blocchi = $stato['blocks'];
        ksort($blocchi);

        foreach ($blocchi as $blocco) {
            if ($blocco['type'] !== 'tool_use') {
                $content[] = $blocco;

                if ($blocco['type'] === 'text') {
                    $testo .= $blocco['text'];
                }

                continue;
            }

            // Una stringa vuota è uno strumento senza argomenti, non uno
            // troncato.
            $input = json_decode($blocco['json'] === '' ? '{}' : $blocco['json'], true);

            if (! is_array($input)) {
                continue;
            }

            $content[] = ['type' => 'tool_use', 'id' => $blocco['id'], 'name' => $blocco['name'], 'input' => $input];
            $chiamate[] = ['id' => $blocco['id'], 'name' => $blocco['name'], 'input' => $input];
        }

        return (object) [
            'content' => $content,
            'text' => $testo,
            'toolUses' => $chiamate,
            'stopReason' => (string) $stato['stopReason'],
        ];
    }

    /**
     * Il turno è finito i giri: si dà conto di quello che si è trovato.
     *
     * Prima qui c'era una frase fissa che diceva «ecco cosa ho raccolto» e poi
     * non raccontava niente. I risultati degli strumenti erano tutti in
     * `$messages` — bastava farli leggere — ma nessuno lo faceva, quindi la
     * risposta prometteva un resoconto e ne consegnava zero. Sopra restavano le
     * pastiglie con i nomi degli strumenti, che dicono quali sono stati usati,
     * non cosa hanno risposto.
     *
     * Una chiamata in più, in cui **non può usare strumenti**: è il punto.
     * Permetterglielo vorrebbe dire che il tetto non è un tetto — ne
     * chiamerebbe un altro e si ricomincerebbe da capo. Così l'unica cosa che
     * può fare è parlare di quello che ha già in mano. Le definizioni restano
     * nella richiesta e a vietarli è `toolChoice: none`: toglierle cambierebbe
     * quello che sta davanti ai ragionamenti, e dai modelli 5.6 l'API rifiuta.
     *
     * Costa un giro in più, ma solo nel caso raro in cui i sei non sono
     * bastati; e comunque meno di una domanda rifatta da zero, che è quello
     * che una persona fa quando non riceve risposta.
     *
     * @param  array<int, array<string, mixed>>  $system
     * @param  array<int, array<string, mixed>>  $schemas
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array{tool: string, summary: ?string}>  $steps
     * @param  array<string, Tool>  $registry
     * @return array<string, mixed>
     */
    private function resoconto(
        Client $client,
        string $model,
        Topic $topic,
        array $system,
        array $schemas,
        array $messages,
        array $steps,
        array $registry,
        int $riprese = 0,
        ?callable $onText = null,
    ): array {
        $messages = $this->messaggiDiChiusura($messages);

        try {
            Budget::guard();

            $testo = trim($this->call($client, $model, $system, $messages, $schemas, 4096, $onText, soloTesto: true)->text);
        } catch (TurnStopped $stopped) {
            /*
             * «Ferma» non si inghiotte: nel catch generico qui sotto il turno
             * risulterebbe concluso, e il testo di ripiego finirebbe sopra al
             * resoconto che la persona stava leggendo.
             */
            throw $stopped->withChecked(trim($this->uscito) !== '' ? $this->checked(trim($this->uscito), $steps, $registry) : null, $steps);
        } catch (Throwable) {
            // Il tetto di spesa, la rete, l'API. Se anche il resoconto non
            // riesce, quello che è stato fatto va detto lo stesso: sparire
            // dopo aver eseguito degli strumenti è la cosa peggiore.
            $testo = '';
        }

        /*
         * Gli appunti si salvano solo se il resoconto è uscito: senza, non c'è
         * stata nessuna domanda «vuoi che continui?» a cui un «sì» possa
         * rispondere.
         */
        if ($testo !== '') {
            ResumeNotes::remember($topic, [...$messages, ['role' => 'assistant', 'content' => $testo]], $steps, $riprese);
        }

        return $this->esitoResoconto($testo, $steps, $registry) + ['outOfRounds' => true];
    }

    /**
     * La chiusura del turno, dato quello che il modello è riuscito a dire.
     *
     * Sta a parte dalla chiamata perché la chiamata non è provabile — il
     * servizio dell'SDK è `final`, quindi non si sostituisce — mentre questa
     * decisione sì, ed è quella che sbagliava: a testo vuoto bisogna dirlo,
     * non promettere un resoconto che non c'è.
     *
     * @param  array<int, array{tool: string, summary: ?string}>  $steps
     * @param  array<string, Tool>  $registry
     * @return array<string, mixed>
     */
    private function esitoResoconto(string $testo, array $steps, array $registry): array
    {
        if (trim($testo) === '') {
            // Sparire dopo aver eseguito degli strumenti è la cosa peggiore:
            // quello che è stato scritto resta scritto, e va detto.
            return [
                'content' => 'Ho fatto '.self::MAX_ROUNDS.' passaggi senza arrivare in fondo, e non sono riuscito nemmeno a riassumerteli. '
                    .($steps === []
                        ? 'Non avevo ancora eseguito niente.'
                        : 'Qui sopra vedi cosa ho eseguito: quello che ha scritto qualcosa resta scritto.')
                    .' Dimmi tu come procedere.',
                'steps' => $steps,
            ];
        }

        return ['content' => $this->checked(trim($testo), $steps, $registry), 'steps' => $steps];
    }

    /**
     * La storia, più la richiesta di tirare le somme.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<int, array<string, mixed>>
     */
    private function messaggiDiChiusura(array $messages): array
    {
        $messages[] = ['role' => 'user', 'content' => self::CHIUSURA];

        return $messages;
    }

    /**
     * Toglie i segnaposto di cache lasciati dai giri precedenti.
     *
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<int, array<string, mixed>>
     */
    private function withoutStaleBreakpoints(array $messages): array
    {
        foreach ($messages as $i => $messaggio) {
            if (! is_array($messaggio['content'] ?? null)) {
                continue;
            }

            foreach ($messaggio['content'] as $j => $blocco) {
                if (is_array($blocco) && isset($blocco['cacheControl'])) {
                    unset($messages[$i]['content'][$j]['cacheControl']);
                }
            }
        }

        return $messages;
    }

    /**
     * Gli strumenti di questa conversazione, e nessun altro.
     *
     * @return array<string, Tool>
     */
    private function tools(Topic $topic): array
    {
        return collect($topic->tools())->keyBy(fn (Tool $t): string => $t->name())->all();
    }

    /**
     * @param  array<string, Tool>  $registry
     * @return array<int, array<string, mixed>>
     */
    private function schemas(array $registry): array
    {
        return collect($registry)->map(fn (Tool $t): array => [
            'name' => $t->name(),
            'description' => $t->description(),
            'inputSchema' => $t->schema(),
        ])->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function history(string $question, Topic $topic): array
    {
        $precedenti = AssistantMessage::query()
            ->where('topic', $topic->value)
            ->where('status', 'done')
            ->orderByDesc('id')
            // Gli ultimi scambi bastano a tenere il filo; l'intera storia
            // crescerebbe a ogni turno e verrebbe pagata di nuovo ogni volta.
            ->limit(12)
            ->get()
            ->reverse()
            ->values();

        $messages = $precedenti
            ->filter(fn (AssistantMessage $m): bool => filled($m->content))
            ->map(fn (AssistantMessage $m): array => ['role' => $m->role, 'content' => $m->content])
            ->values()
            ->all();

        /*
         * La domanda di questo turno è GIÀ una riga in tabella: la pagina la
         * scrive prima di mettere il lavoro in coda, ed è a stato «done»,
         * quindi la storia qui sopra la comprende.
         *
         * Senza questo controllo finiva nel prompt due volte — una dalla
         * storia e una appesa in fondo — e il modello si trovava davanti due
         * messaggi dell'utente identici di fila. Il 26/08 se n'è accorto e
         * l'ha scritto in chat ("la tua chat mi è arrivata due volte"); prima
         * di allora era passata inosservata, che è la parte peggiore: un
         * doppione così non rompe niente, sposta solo le probabilità verso il
         * fare la cosa due volte.
         *
         * Resta appesa quando non c'è (chiamate diverse da quella della
         * pagina, per esempio dai test), così `run()` funziona da sola.
         */
        $ultimo = end($messages) ?: null;

        if ($ultimo === null || $ultimo['role'] !== 'user' || $ultimo['content'] !== $question) {
            $messages[] = ['role' => 'user', 'content' => $question];
        }

        return $messages;
    }

    /**
     * I dati fisici di chi sta scrivendo.
     *
     * Ricavati dal profilo a ogni turno, mai scritti nel prompt: un'età messa
     * a mano è giusta il giorno in cui la scrivi, e il peso cambia. Così fra
     * dieci anni la frase è ancora vera senza che nessuno l'abbia aggiornata.
     *
     * Va solo nella chat salute. Il consulente delle spese non ha motivo di
     * sapere quanto pesi: è la stessa riga che separa le due conversazioni, e
     * qui costerebbe anche dei token a ogni domanda.
     */
    private function profilo(): string
    {
        $user = Auth::user();

        if ($user === null) {
            return '';
        }

        $parti = [];

        if (($eta = Energy::age($user)) !== null) {
            $parti[] = "{$eta} anni";
        }

        if ($user->height_cm !== null) {
            $parti[] = 'alto '.number_format($user->height_cm / 100, 2, ',', '').' m';
        }

        $peso = BodyMetric::query()->whereNotNull('weight_kg')->orderByDesc('measured_on')->first();

        if ($peso !== null) {
            $parti[] = 'ultimo peso registrato '.number_format((float) $peso->weight_kg, 1, ',', '')
                .' kg il '.$peso->measured_on->format('d/m/Y');
        }

        if (($basale = Energy::basalRate($user)) !== null) {
            $parti[] = "metabolismo basale stimato {$basale} kcal";
        }

        return $parti === [] ? '' : 'Dati fisici: '.implode(', ', $parti).'.';
    }

    /**
     * Come chiamare chi sta scrivendo.
     *
     * Il prompt è impersonale, quindi il nome arriva da qui. Senza, il modello
     * si rivolge a «l'utente», che è il tono di un modulo e non di qualcuno
     * che ti allena.
     */
    private static function nome(User $user): string
    {
        return Str::of((string) $user->name)->trim()->explode(' ')->first() ?: 'La persona';
    }

    /**
     * Il contesto che la persona ha scritto di suo pugno per gli assistenti.
     *
     * Sono istruzioni sue, non dati letti da uno strumento: gli obiettivi di
     * peso, gli attrezzi che ha in casa, com'è fatta la sua entrata. È la
     * ragione per cui il prompt può restare impersonale — le cose che valgono
     * per una persona sola stanno nella sua riga, non nel codice.
     *
     * Quello generale va a tutti e due; gli altri due restano ciascuno nella
     * propria conversazione, che è la stessa divisione che vale per gli
     * strumenti.
     *
     * @return array<int, string>
     */
    private function contestoPersonale(Topic $topic): array
    {
        $user = Auth::user();

        if ($user === null) {
            return [];
        }

        $righe = [];

        if (filled($user->assistant_notes)) {
            $righe[] = 'Contesto che '.static::nome($user).' ha scritto per te: '.trim($user->assistant_notes);
        }

        $specifico = match ($topic) {
            Topic::Health => $user->health_notes,
            Topic::Finance => $user->finance_notes,
            Topic::Content => null,
        };

        if (filled($specifico)) {
            $righe[] = match ($topic) {
                Topic::Health => 'Su salute e allenamento: '.trim($specifico),
                Topic::Finance => 'Sulle sue finanze: '.trim($specifico),
                Topic::Content => '',
            };
        }

        return $righe;
    }

    /**
     * Il prompt in due blocchi, e l'ordine non è estetico.
     *
     * Il primo — regole e ruolo — non cambia mai, e insieme alle definizioni
     * degli strumenti forma il prefisso che viene messo in cache: rileggerlo
     * costa un decimo di rimandarlo. Il secondo porta quello che cambia (la
     * data, il peso, l'elenco delle categorie) e sta DOPO, perché un solo
     * carattere diverso prima del punto di cache la annulla tutta.
     *
     * @return array<int, array<string, mixed>>
     */
    private function systemBlocks(Topic $topic): array
    {
        return [
            [
                'type' => 'text',
                'text' => $topic->staticPrompt()."\n\n".self::FORMATO,
                'cacheControl' => ['type' => 'ephemeral'],
            ],
            [
                'type' => 'text',
                'text' => $this->contesto($topic),
            ],
        ];
    }

    /** Quello che cambia da un giorno all'altro, tenuto fuori dalla cache. */
    private function contesto(Topic $topic): string
    {
        $user = Auth::user();

        $righe = ['Oggi è '.now()->translatedFormat('l j F Y').'.'];

        if ($user !== null) {
            $righe[] = 'Stai parlando con '.static::nome($user).'.';
        }

        // I dati fisici solo dove servono: alle spese non interessa il peso.
        if ($topic === Topic::Health && ($profilo = $this->profilo()) !== '') {
            $righe[] = $profilo;
        }

        $righe = array_merge($righe, $this->contestoPersonale($topic));

        if ($topic === Topic::Finance) {
            $righe[] = 'Categorie disponibili: '
                .Category::query()->orderBy('name')->pluck('name')->implode(', ');
        }

        /*
         * I buchi di oggi e domani, contati qui e non dedotti dal modello.
         *
         * Un promemoria si legge finché è vero: uno inventato — o uno che
         * chiede quello che è già stato registrato — insegna a saltarli tutti,
         * e allora tanto valeva non averli. Sta nel blocco variabile perché
         * cambia a ogni registrazione: davanti al punto di cache la
         * annullerebbe a ogni turno.
         */
        // Il profilo editoriale: è di una persona sola, quindi sta qui e non nelle regole.
        if ($topic === Topic::Content) {
            $righe[] = ContentPrompt::context();
        }

        if ($topic === Topic::Health) {
            $righe[] = Gaps::line(CarbonImmutable::now());
        }

        return implode("\n", $righe);
    }

    /**
     * Intercetta la risposta che annuncia una scrittura mai avvenuta.
     *
     * È un controllo su un fatto, non un'ipotesi sull'intenzione: se il testo
     * dice "l'ho registrato" e in questo turno non è stato eseguito nessuno
     * strumento che scrive, l'affermazione è falsa. Il lavoro vero lascia
     * sempre una traccia.
     *
     * @param  array<int, array{tool: string, summary: ?string}>  $steps
     * @param  array<string, Tool>  $registry
     */
    private function checked(string $content, array $steps, array $registry): string
    {
        if ($this->somethingWasWritten($steps, $registry)) {
            return $content;
        }

        // «Non ho salvato niente» è la frase onesta, non quella da fermare:
        // le negazioni si tolgono prima di cercare l'affermazione. Senza,
        // l'avviso scattava proprio quando il modello diceva la verità, e
        // l'avviso stesso, finito nello storico, lo spingeva a ripeterla.
        $affermazioni = preg_replace(self::NEGATED_WRITE, '', $content) ?? $content;

        if (preg_match(self::CLAIMS_A_WRITE, $affermazioni) !== 1) {
            return $content;
        }

        return '⚠️ **Attenzione: non ho registrato niente.** Qui sotto scrivo di averlo fatto, ma non ho eseguito nessuna operazione. '
            ."Chiedimelo di nuovo, così lo faccio davvero.\n\n---\n\n".$content;
    }

    /**
     * @param  array<int, array{tool: string, summary: ?string}>  $steps
     * @param  array<string, Tool>  $registry
     */
    private function somethingWasWritten(array $steps, array $registry): bool
    {
        foreach ($steps as $step) {
            $tool = $registry[$step['tool']] ?? null;

            // Uno strumento che non risulta al registro conta come scrittura:
            // è il verso giusto in cui sbagliare. Tacere davanti a un "fatto!"
            // falso costa una registrazione da rifare; accusare un "fatto!"
            // vero costa la fiducia nell'avviso, e allora non lo legge più
            // nessuno.
            if ($tool === null || $tool instanceof ChangesSomething) {
                return true;
            }
        }

        return false;
    }
}
