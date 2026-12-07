<x-filament-panels::page>
    @php
        $etichette = [
            'crea_categoria' => '🏷️ Nuova categoria',
            'registra_sonno' => '🌙 Sonno',
            'registra_allenamento' => '🏃 Allenamento',
            'registra_pasto' => '🍽️ Pasto',
            'registra_giornata' => '💧 Giornata',
            'registra_peso' => '⚖️ Peso',
            'riepilogo_salute' => '📊 Riepilogo salute',
            'cerca_movimenti' => '🔎 Ricerca movimenti',
            'classifica_movimenti' => '🏷️ Classificazione',
            'riepilogo_spese' => '💶 Riepilogo spese',
            'bilancio_calorico' => '🔥 Bilancio calorico',
            'imposta_piano' => '🎯 Obiettivo',
            'pianifica_pasto' => '📋 Pasto previsto',
            'cerca_registrazioni' => '🔎 Ricerca registrazioni',
            'modifica_pasto' => '✏️ Pasto corretto',
            'modifica_allenamento' => '✏️ Allenamento corretto',
        ];
        // Chiesto una volta sola: mentre l'assistente lavora la pagina si
        // ridisegna ogni secondo, e una query per messaggio diventa una
        // conversazione che rallenta proprio mentre si allunga.
        $thinking = $this->thinking;
        // Una volta sola: la pagina si ridisegna ogni secondo mentre lavora.
        $scrivono = $this->topic()->writingTools();
    @endphp

    {{-- Il CSS precompilato del pannello non porta le utility Tailwind nelle
         view custom, quindi la chat si veste qui, con classi sue. --}}
    <style>
        .ga-chat { display: flex; flex-direction: column; height: calc(100vh - 16rem); min-height: 28rem;
            border: 1px solid rgb(228 228 231); border-radius: .875rem; background: #fff; overflow: hidden; }
        .dark .ga-chat { border-color: rgb(63 63 70); background: rgb(24 24 27); }

        /* Barra in alto: la scelta del modello. Sta qui e non nelle
           impostazioni perché è una decisione che si prende guardando la
           conversazione — «questa domanda merita Opus» — non una volta per
           tutte in un'altra schermata. */
        .ga-top { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap;
            padding: .5rem .75rem; border-bottom: 1px solid rgb(228 228 231); background: rgb(250 250 250); }
        .dark .ga-top { border-color: rgb(63 63 70); background: rgb(31 31 34); }
        .ga-top-label { font-size: .7rem; letter-spacing: .04em; text-transform: uppercase; color: rgb(113 113 122); }
        .ga-model { font-size: .8125rem; color: rgb(39 39 42); border: 1px solid rgb(212 212 216); border-radius: .5rem;
            padding: .25rem 1.75rem .25rem .5rem; background: #fff; cursor: pointer; max-width: 100%; }
        .dark .ga-model { background: rgb(39 39 42); border-color: rgb(63 63 70); color: rgb(228 228 231); }
        .ga-model:focus { outline: none; border-color: rgb(79 70 229); }
        .ga-newmodels { font-size: .72rem; color: rgb(67 56 202); background: rgb(238 242 255);
            border: 1px solid rgb(224 231 255); border-radius: 9999px; padding: .15rem .5rem; cursor: help; white-space: nowrap; }
        .dark .ga-newmodels { background: rgb(49 46 129); color: rgb(199 210 254); border-color: rgb(67 56 202); }
        .ga-cost { margin-left: auto; font-size: .72rem; color: rgb(113 113 122); white-space: nowrap; }

        @media (max-width: 40rem) {
            .ga-top-label { display: none; }
            .ga-model { flex: 1 1 10rem; min-width: 0; }
            /* Via il promemoria: dice di aggiungere un prezzo in
               config/ai.php e si legge solo passandoci sopra col mouse.
               Nessuna delle due cose si fa da un telefono. */
            .ga-newmodels { display: none; }
        }

        .ga-msgs { flex: 1; overflow-y: auto; padding: 1.25rem; display: flex; flex-direction: column; gap: 1rem; }

        .ga-row { display: flex; gap: .625rem; }
        .ga-row.mine { justify-content: flex-end; }
        .ga-col { display: flex; flex-direction: column; gap: .375rem; max-width: 44rem; min-width: 0; }

        .ga-bubble { padding: .625rem 1rem; border-radius: 1.1rem; font-size: .875rem; line-height: 1.55; min-width: 0; }
        /* La domanda resta testo com'è stato scritto; la risposta è markdown. */
        .ga-bubble.mine, .ga-bubble.failed { white-space: pre-wrap; }
        .ga-bubble.mine { background: rgb(79 70 229); color: #fff; border-bottom-right-radius: .3rem; }
        .ga-bubble.theirs { background: rgb(244 244 245); color: rgb(24 24 27); border-bottom-left-radius: .3rem; }
        .dark .ga-bubble.theirs { background: rgb(39 39 42); color: rgb(228 228 231); }
        .ga-bubble.failed { background: rgb(254 242 242); color: rgb(185 28 28); }
        .ga-bubble.waiting { display: inline-flex; align-items: center; gap: .5rem; color: rgb(113 113 122);
            background: rgb(244 244 245); border-bottom-left-radius: .3rem; }
        .dark .ga-bubble.waiting { background: rgb(39 39 42); }

        /* La risposta mentre si scrive: un cursore in fondo all'ultimo blocco,
           così sta sulla riga del testo invece che sotto. */
        .ga-stream .ga-md > *:last-child::after { content: '\258D'; margin-left: .1rem; color: rgb(161 161 170);
            animation: ga-blink 1.1s steps(2, start) infinite; }
        @keyframes ga-blink { 0%, 100% { opacity: 1; } 50% { opacity: 0; } }

        /* Il markdown della risposta. */
        .ga-md > :first-child { margin-top: 0; }
        .ga-md > :last-child { margin-bottom: 0; }
        .ga-md p { margin: .5rem 0; }
        .ga-md ul, .ga-md ol { margin: .5rem 0; padding-left: 1.25rem; }
        .ga-md ul { list-style: disc; }
        .ga-md ol { list-style: decimal; }
        .ga-md li { margin: .15rem 0; }
        .ga-md h1, .ga-md h2, .ga-md h3 { font-weight: 600; margin: .75rem 0 .35rem; line-height: 1.3; }
        .ga-md h1 { font-size: 1.05rem; } .ga-md h2 { font-size: 1rem; } .ga-md h3 { font-size: .95rem; }
        .ga-md strong { font-weight: 600; }
        .ga-md a { color: rgb(79 70 229); text-decoration: underline; }
        .ga-md code { background: rgba(0,0,0,.06); padding: .1rem .3rem; border-radius: .3rem; font-size: .85em; }
        .ga-md pre { background: rgba(0,0,0,.06); padding: .6rem .75rem; border-radius: .5rem; overflow-x: auto; margin: .5rem 0; }
        .ga-md pre code { background: transparent; padding: 0; }
        .ga-md blockquote { border-left: 3px solid rgba(0,0,0,.15); padding-left: .75rem; margin: .5rem 0; color: rgb(113 113 122); }
        .ga-md hr { border: 0; border-top: 1px solid rgba(0,0,0,.1); margin: .75rem 0; }

        /* Tabelle e blocchi di testo, ognuno col suo «Copia» (ChatMarkdown).
           La tabella scorre dentro il suo riquadro: dal telefono una colonna
           di descrizioni lunghe non deve allargare la pagina intera. */
        .ga-blk { position: relative; margin: .5rem 0; }
        .ga-blk-copy { display: inline-flex; align-items: center; gap: .25rem; border: 0; background: transparent; cursor: pointer;
            padding: .15rem .4rem; border-radius: .375rem; font-size: .72rem; color: rgb(113 113 122); float: right; margin: 0 0 .15rem .5rem; }
        .ga-blk-copy:hover { background: rgba(0,0,0,.06); color: rgb(63 63 70); }
        .ga-blk-copy svg { width: .85rem; height: .85rem; }
        .ga-blk-scroll { clear: both; overflow-x: auto; max-width: 100%; border: 1px solid rgba(0,0,0,.1); border-radius: .5rem; background: #fff; }
        .ga-md table { border-collapse: collapse; width: 100%; font-size: .8rem; line-height: 1.4; }
        .ga-md th, .ga-md td { padding: .35rem .6rem; border-bottom: 1px solid rgba(0,0,0,.08); text-align: left; vertical-align: top; }
        .ga-md th { font-weight: 600; background: rgba(0,0,0,.03); white-space: nowrap; }
        .ga-md tr:last-child td { border-bottom: 0; }
        .ga-md td + td, .ga-md th + th { border-left: 1px solid rgba(0,0,0,.06); }
        .ga-blk--pre pre { clear: both; white-space: pre-wrap; word-break: break-word; }
        /* Un testo da incollare altrove (```text) si legge come testo, non come codice. */
        .ga-md pre code.language-text { font-family: inherit; font-size: inherit; }
        .dark .ga-md code, .dark .ga-md pre { background: rgba(255,255,255,.07); }
        .dark .ga-md a { color: rgb(165 180 252); }
        .dark .ga-md blockquote { border-left-color: rgba(255,255,255,.2); color: rgb(161 161 170); }
        .dark .ga-md hr { border-top-color: rgba(255,255,255,.12); }
        .dark .ga-blk-scroll { background: rgba(0,0,0,.2); border-color: rgba(255,255,255,.12); }
        .dark .ga-md th { background: rgba(255,255,255,.05); }
        .dark .ga-md th, .dark .ga-md td { border-bottom-color: rgba(255,255,255,.08); }
        .dark .ga-md td + td, .dark .ga-md th + th { border-left-color: rgba(255,255,255,.06); }
        .dark .ga-blk-copy { color: rgb(161 161 170); }
        .dark .ga-blk-copy:hover { background: rgba(255,255,255,.08); color: rgb(228 228 231); }

        /* Sotto la risposta: copiarla, e su quale modello girava. Si vede
           passandoci sopra, perché non è il gesto principale; su touch non
           c'è un «sopra», quindi lì resta visibile. */
        .ga-meta { display: flex; align-items: center; gap: .5rem; font-size: .7rem; color: rgb(161 161 170);
            opacity: 0; transition: opacity .12s ease; }
        .ga-row:hover .ga-meta, .ga-meta:focus-within { opacity: 1; }
        @media (hover: none) { .ga-meta { opacity: 1; } }
        .ga-act { display: inline-flex; align-items: center; gap: .25rem; border: 0; background: transparent; cursor: pointer;
            padding: .15rem .4rem; border-radius: .375rem; font-size: .72rem; color: rgb(113 113 122); }
        .ga-act:hover { background: rgb(244 244 245); color: rgb(63 63 70); }
        .dark .ga-act:hover { background: rgb(39 39 42); color: rgb(228 228 231); }
        .ga-interrupted { font-size: .72rem; color: rgb(161 161 170); }

        .ga-queued { display: flex; align-items: center; gap: .4rem; padding: 0 .75rem .5rem; font-size: .78rem; color: rgb(113 113 122); }
        .ga-queued span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        /* Gli strumenti usati: è quello che rende verificabile un "l'ho
           registrato" invece di doverci credere sulla parola. */
        .ga-steps { display: flex; flex-wrap: wrap; gap: .375rem; }
        .ga-chip { display: inline-flex; align-items: center; gap: .375rem; padding: .2rem .55rem; border-radius: 9999px;
            background: rgb(238 242 255); color: rgb(67 56 202); font-size: .72rem; }
        .dark .ga-chip { background: rgb(49 46 129); color: rgb(199 210 254); }
        .ga-chip .muted { opacity: .75; }
        /* Lo strumento che sta girando adesso: arriva appena il modello lo
           apre, prima che abbia un esito. */
        .ga-chip.is-running::before { content: ''; width: .45rem; height: .45rem; border-radius: 9999px; background: currentColor;
            animation: ga-pulse 1s ease-in-out infinite; }
        @keyframes ga-pulse { 0%, 100% { opacity: .25; transform: scale(.8); } 50% { opacity: 1; transform: scale(1); } }

        /* Il link alla dashboard sotto una risposta che ha registrato
           qualcosa. Da telefono è il gesto naturale dopo aver dettato un
           pasto: vedere che è finito dove doveva. */
        .ga-vedi { display: inline-flex; align-items: center; gap: .3rem; align-self: flex-start;
            font-size: .75rem; font-weight: 500; text-decoration: none; padding: .3rem .7rem;
            border-radius: 9999px; border: 1px solid rgb(224 231 255); background: rgb(238 242 255);
            color: rgb(67 56 202); }
        .ga-vedi:hover { background: rgb(224 231 255); }
        .dark .ga-vedi { background: rgb(49 46 129); border-color: rgb(67 56 202); color: rgb(199 210 254); }

        .ga-form { display: flex; gap: .5rem; padding: .75rem; border-top: 1px solid rgb(228 228 231); align-items: flex-end; }
        .dark .ga-form { border-color: rgb(63 63 70); }
        .ga-form textarea { flex: 1; resize: none; border: 1px solid rgb(212 212 216); border-radius: .625rem;
            padding: .5rem .75rem; font-size: .875rem; font-family: inherit; background: #fff; color: rgb(24 24 27); }
        .dark .ga-form textarea { background: rgb(39 39 42); border-color: rgb(63 63 70); color: rgb(228 228 231); }
        .ga-form textarea:focus { outline: none; border-color: rgb(79 70 229); }

        .ga-empty { margin: auto; text-align: center; color: rgb(113 113 122); font-size: .875rem; max-width: 30rem; line-height: 1.6; }
        .ga-empty code { background: rgb(244 244 245); padding: .1rem .35rem; border-radius: .25rem; font-size: .8125rem; }
        .dark .ga-empty code { background: rgb(39 39 42); }

        /* Da telefono lo schermo è già poco: 16rem di margine lasciavano alla
           conversazione una finestrella. Ed è dal telefono che si detta un
           pasto appena finito di mangiare, cioè il momento in cui questa
           schermata serve davvero. */
        @media (max-width: 40rem) {
            .ga-chat { height: calc(100vh - 11rem); }
            .ga-msgs { padding: .875rem; }
            .ga-col { max-width: 100%; }
            .ga-form { padding: .5rem; }
        }
    </style>

    <div class="ga-chat">
        <div class="ga-top">
            <span class="ga-top-label">Modello</span>
            <select wire:model.live="chatModel" class="ga-model">
                @foreach ($this->modelOptions as $valore => $etichetta)
                    <option value="{{ $valore }}">{{ $etichetta }}</option>
                @endforeach
            </select>

            @if (! empty($this->newModels))
                {{-- «Non abilitati», non «nuovi»: l'elenco può contenere anche
                     modelli più VECCHI di quello che usiamo, che nessuno ha mai
                     voluto accendere. Chiamarli nuovi è una bugia piccola, e le
                     bugie piccole su un avviso insegnano a saltarlo — compresa
                     la volta in cui esce davvero qualcosa di nuovo. --}}
                <span class="ga-newmodels"
                      title="Disponibili sull'account ma non abilitati. Per renderne uno scegliibile serve un prezzo in App\Ai\Pricing: {{ implode(', ', array_keys($this->newModels)) }}">
                    ✨ {{ count($this->newModels) }} non abilitati
                </span>
            @endif

            <span class="ga-cost">{{ $this->costoDelMese }}</span>
        </div>

        <div
            class="ga-msgs"
            {{-- 750 ms: la riga si riempie ogni 250 ms, e la ricarica decide
                 quanto la risposta sembra viva. --}}
            @if ($thinking || $this->queued !== '') wire:poll.750ms="refreshMessages" @endif
            x-data="{
                init() {
                    this.$nextTick(() => this.$el.scrollTop = this.$el.scrollHeight);
                    // Segue la conversazione che cresce, ma solo se si stava
                    // già guardando il fondo: chi è risalito a rileggere non va
                    // strappato in basso a ogni aggiornamento.
                    let attaccato = true;
                    this.$el.addEventListener('scroll', () => {
                        attaccato = this.$el.scrollHeight - this.$el.scrollTop - this.$el.clientHeight < 80;
                    });
                    new MutationObserver(() => { if (attaccato) this.$el.scrollTop = this.$el.scrollHeight; })
                        .observe(this.$el, { childList: true, subtree: true, characterData: true });
                },
            }"
        >
            @forelse ($this->messages as $messaggio)
                @if ($messaggio->role === 'user')
                    <div class="ga-row mine" wire:key="m-{{ $messaggio->id }}">
                        <div class="ga-col" style="align-items: flex-end;">
                            <div class="ga-bubble mine">{{ $messaggio->content }}</div>
                        </div>
                    </div>
                @else
                    <div class="ga-row" wire:key="m-{{ $messaggio->id }}">
                        <div class="ga-col">
                            @if (! empty($messaggio->steps))
                                <div class="ga-steps">
                                    @foreach ($messaggio->steps as $passo)
                                        <span @class(['ga-chip', 'is-running' => $messaggio->status === 'pending' && ! empty($passo['running'])])>
                                            <span>{{ $etichette[$passo['tool']] ?? $passo['tool'] }}</span>
                                            @if (! empty($passo['summary']))
                                                <span class="muted">· {{ $passo['summary'] }}</span>
                                            @endif
                                        </span>
                                    @endforeach
                                </div>
                            @endif

                            @if ($messaggio->status === 'pending' && ! $thinking)
                                {{-- `pending` da troppo: nessuno ha preso il turno
                                     (worker fermo) o è morto senza dirlo. «Sto
                                     lavorando…» per sempre è peggio di dirlo. --}}
                                <div class="ga-bubble failed">La risposta non è arrivata. Riprova: se succede di nuovo, il worker della coda è fermo.</div>
                            @elseif ($messaggio->status === 'pending' && blank($messaggio->content))
                                <div class="ga-bubble waiting">
                                    <x-filament::loading-indicator class="h-4 w-4" />
                                    Sto lavorando…
                                </div>
                            @elseif ($messaggio->status === 'failed')
                                <div class="ga-bubble failed">{{ $messaggio->content }}</div>
                            @elseif ($messaggio->status === 'stopped' && blank($messaggio->content))
                                <div class="ga-bubble waiting">Fermato prima che cominciasse a scrivere.</div>
                            @else
                                {{-- La stessa bolla mentre si scrive e a cosa
                                     finita: cresce il testo, non il contenitore,
                                     così la risposta non salta di forma
                                     all'ultima parola. --}}
                                <div @class(['ga-bubble', 'theirs', 'ga-stream' => $messaggio->status === 'pending'])>
                                    <div class="ga-md">{!! \App\Assistant\ChatMarkdown::render($messaggio->content) !!}</div>
                                </div>
                            @endif

                            @if (filled($messaggio->content) && in_array($messaggio->status, ['done', 'stopped'], true))
                                <div class="ga-meta">
                                    <button
                                        type="button"
                                        class="ga-act"
                                        x-data="{ done: false }"
                                        x-on:click="navigator.clipboard.writeText(@js($messaggio->content)).then(() => { done = true; setTimeout(() => done = false, 1500) })"
                                        title="Copia la risposta"
                                    >
                                        <x-filament::icon icon="heroicon-m-clipboard-document" style="width:.85rem;height:.85rem" />
                                        <span x-text="done ? 'Copiato' : 'Copia'">Copia</span>
                                    </button>
                                    @if ($messaggio->status === 'stopped')
                                        <span class="ga-interrupted">Risposta interrotta</span>
                                    @endif
                                    @if ($nome = $this->modelName($messaggio->model))
                                        <span title="{{ $messaggio->model }}">{{ $nome }}</span>
                                    @endif
                                </div>
                            @endif

                            {{-- Solo dove qualcosa è stato scritto davvero: un
                                 link sotto ogni risposta diventa arredamento e
                                 smette di voler dire «guarda qui». --}}
                            @if (collect($messaggio->steps ?? [])->pluck('tool')->intersect($scrivono)->isNotEmpty())
                                @if ($this->topic() === \App\Assistant\Topic::Content)
                                    <a class="ga-vedi" href="{{ \App\Filament\Pages\ContentBoard::getUrl() }}">
                                        <x-filament::icon icon="heroicon-m-view-columns" style="width:.85rem;height:.85rem" />
                                        Apri la board
                                    </a>
                                @else
                                    <a class="ga-vedi" href="{{ \App\Filament\Pages\Dashboard::getUrl() }}">
                                        <x-filament::icon icon="heroicon-m-chart-bar" style="width:.85rem;height:.85rem" />
                                        Vedi come sei messo oggi
                                    </a>
                                @endif
                            @endif
                        </div>
                    </div>
                @endif
            @empty
                <div class="ga-empty">
                    @if ($this->topic() === \App\Assistant\Topic::Health)
                        Raccontami com'è andata e lo registro io.<br><br>
                        <code>ieri ho corso 40 minuti e dormito male</code><br>
                        <code>stamattina peso 78,4</code><br>
                        <code>come sono andato ieri con le calorie?</code>
                    @elseif ($this->topic() === \App\Assistant\Topic::Content)
                        Facciamo l'intervista della settimana, o lavoriamo su un post.<br><br>
                        <code>facciamo l'intervista di questa settimana</code><br>
                        <code>scrivi la bozza dell'idea sul cambio gestionale</code><br>
                        <code>cosa ho programmato per la prossima settimana?</code>
                    @else
                        Chiedimi dei tuoi soldi.<br><br>
                        <code>quanto ho speso di bar questo mese?</code><br>
                        <code>cosa c'è ancora da classificare?</code><br>
                        <code>i bonifici a Paolo sono giroconti, segnali</code>
                    @endif
                </div>
            @endforelse
        </div>

        <form class="ga-form" wire:submit.prevent="send">
            <textarea
                wire:model="question"
                rows="2"
                placeholder="{{ $thinking ? 'Sto lavorando: scrivi pure, parte appena ho finito (Esc per fermarmi)…' : 'Scrivi qui…' }}"
                x-data
                x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.send(); }"
                x-on:keydown.escape="$wire.stop()"
            ></textarea>
            @if ($thinking)
                <x-filament::button type="button" color="gray" icon="heroicon-m-stop" wire:click="stop">
                    Ferma
                </x-filament::button>
            @endif
            <x-filament::button type="submit" icon="heroicon-m-paper-airplane">Invia</x-filament::button>
        </form>
        @if ($this->queued !== '')
            <div class="ga-queued">
                <x-filament::icon icon="heroicon-m-clock" style="width:.9rem;height:.9rem;flex:none" />
                <span>In attesa che finisca: «{{ \Illuminate\Support\Str::limit($this->queued, 80) }}»</span>
                <button type="button" class="ga-act" wire:click="$set('queued', '')">Annulla</button>
            </div>
        @endif
    </div>

    @script
    <script>
        /*
         * Il «Copia» di una tabella o di un blocco (App\Assistant\ChatMarkdown).
         *
         * La tabella va negli appunti in due forme: testo con i tab, che su un
         * foglio di calcolo mette ogni valore nella sua colonna, e HTML, che in
         * un documento o in una mail incolla una tabella vera. Il markdown con
         * le barre verticali non serve a nessuno dei due.
         */
        window.gaCopyBlock = async (btn) => {
            const box = btn.closest('.ga-blk');
            try {
                if (btn.dataset.copy === 'table') {
                    const table = box.querySelector('table');
                    const cell = (c) => c.innerText.replace(/\s+/g, ' ').trim();
                    const tsv = [...table.rows].map((r) => [...r.cells].map(cell).join('\t')).join('\n');

                    if (window.ClipboardItem && navigator.clipboard.write) {
                        const copy = table.cloneNode(true);
                        copy.setAttribute('style', 'border-collapse:collapse');
                        copy.querySelectorAll('th,td').forEach((c) => c.setAttribute('style', 'border:1px solid #bbb;padding:4px 8px;text-align:left;vertical-align:top'));
                        await navigator.clipboard.write([new ClipboardItem({
                            'text/plain': new Blob([tsv], { type: 'text/plain' }),
                            'text/html': new Blob([copy.outerHTML], { type: 'text/html' }),
                        })]);
                    } else {
                        await navigator.clipboard.writeText(tsv);
                    }
                } else {
                    await navigator.clipboard.writeText(box.querySelector('pre').innerText.replace(/\n$/, ''));
                }

                return true;
            } catch (e) {
                return false;
            }
        };
    </script>
    @endscript
</x-filament-panels::page>
