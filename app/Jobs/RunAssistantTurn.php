<?php

namespace App\Jobs;

use App\Assistant\Runner;
use App\Assistant\Topic;
use App\Assistant\TurnStopped;
use App\Assistant\TurnStream;
use App\Models\AssistantMessage;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Esegue un turno dell'assistente fuori dalla richiesta web.
 *
 * Una chiamata al modello con qualche giro di strumenti dura dei secondi: in
 * linea diretta significherebbe una pagina che resta appesa e, oltre il minuto,
 * un 504 mentre il lavoro dietro è andato a buon fine.
 *
 * Mentre lavora versa il testo e gli strumenti nella riga della risposta
 * (`TurnStream`), e la pagina, che quella riga la ricarica, li mostra crescere.
 */
class RunAssistantTurn implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(
        public readonly int $userId,
        public readonly int $messageId,
        public readonly string $question,
        public readonly Topic $topic = Topic::Finance,
        public readonly ?string $model = null,
    ) {}

    public function handle(Runner $runner): void
    {
        $user = User::find($this->userId);

        if ($user === null) {
            return;
        }

        /*
         * Il turno gira COME la persona a cui la conversazione appartiene.
         *
         * Gli strumenti leggono e scrivono attraverso i modelli, che si filtrano
         * da soli sull'utente autenticato — e in un job non c'è nessuna
         * sessione: senza questa riga ogni ricerca risponderebbe "niente" e ogni
         * scrittura fallirebbe. L'utente viene rimosso alla fine perché il
         * worker riusa lo stesso processo per il turno successivo, che può
         * essere di un'altra persona.
         */
        Auth::setUser($user);

        $stream = new TurnStream($this->messageId);

        try {
            // Lo stop arriva da un'altra richiesta HTTP, che scrive sulla riga:
            // il worker lo scopre rileggendola, che è l'unico canale che i due
            // processi hanno in comune. Fra un giro e l'altro lo guarda questa
            // funzione, a metà giro `TurnStream`.
            $esito = $runner->run($this->question, $this->topic, fn (): bool => AssistantMessage::query()
                ->withoutGlobalScope('user')
                ->whereKey($this->messageId)
                ->where('status', 'stopped')
                ->exists(), $this->model, $stream);

            $fermato = (bool) ($esito['stopped'] ?? false);

            /*
             * Scritto solo se la riga aspetta ancora questa risposta.
             *
             * `TurnStream` scrive ogni 250 ms, e uno stop che cade fra l'ultima
             * scrittura e la fine del turno non lo fa scattare. Senza la
             * condizione la riga tornava `done` sopra lo stop che la persona
             * aveva appena chiesto.
             */
            $salvate = $this->riga()->where('status', $fermato ? 'stopped' : 'pending')->update([
                'content' => $esito['content'],
                'steps' => json_encode($esito['steps']),
                'status' => $fermato ? 'stopped' : 'done',
                // Segna i turni finiti contro il tetto dei giri: da quando la
                // risposta la scrive il modello, dal testo non si riconoscono
                // più.
                'out_of_rounds' => $esito['outOfRounds'] ?? false,
            ]);

            if ($salvate === 0 && ! $fermato) {
                // Fermato nell'ultimo istante: la risposta c'è ed è già
                // passata dal controllo sulle scritture, quindi si salva
                // quella. L'etichetta resta «fermato», perché è quello che la
                // persona ha fatto.
                $this->riga()->where('status', 'stopped')->update([
                    'content' => $esito['content'],
                    'steps' => json_encode($esito['steps']),
                ]);
            }
        } catch (TurnStopped $stop) {
            /*
             * Fermato mentre scriveva. Quello che era già uscito resta: è una
             * risposta interrotta, non un errore. Il testo è quello guardato da
             * `checked()`, non quello grezzo dello stream, così fermare un turno
             * non lascia a schermo un «l'ho registrato» mai successo.
             */
            $testo = $stop->checked ?? $stream->text();

            $this->riga()->where('status', 'stopped')->update([
                'content' => trim($testo) !== '' ? $testo : null,
                'steps' => json_encode($stop->steps ?? []),
            ]);
        } catch (Throwable $e) {
            // Un turno già fermato a mano non diventa un errore: chi l'ha
            // fermato sa cos'è successo.
            $this->riga()->where('status', 'pending')->update([
                'content' => 'Qualcosa è andato storto: '.$e->getMessage(),
                'status' => 'failed',
            ]);
        } finally {
            Auth::forgetGuards();
        }
    }

    /**
     * Il worker è morto a metà, di solito per il timeout.
     *
     * Senza, la riga restava `pending` per sempre e la pagina continuava a
     * dire «Sto lavorando…». Quello che era già uscito resta, come risposta
     * fermata: spesso la parte utile era già tutta lì.
     */
    public function failed(?Throwable $e): void
    {
        $riga = $this->riga()->where('status', 'pending');

        if ((clone $riga)->whereNotNull('content')->where('content', '!=', '')->exists()) {
            $riga->update(['status' => 'stopped']);

            return;
        }

        $riga->update([
            'content' => 'La risposta non è arrivata in tempo. Riprova con una domanda più circoscritta.',
            'status' => 'failed',
        ]);
    }

    /**
     * La riga di questa risposta, senza il filtro sull'utente: qui l'utente
     * può non essere autenticato (in `failed()` non lo è mai), e l'id basta.
     */
    private function riga(): Builder
    {
        return AssistantMessage::acrossAllUsers()->whereKey($this->messageId);
    }
}
