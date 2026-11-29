<?php

namespace App\Assistant;

use App\Models\AssistantMessage;

/**
 * Il filo fra il turno che gira in coda e la pagina che lo guarda.
 *
 * Fra il worker e il browser non c'è un canale: c'è una riga di tabella e una
 * pagina che la ricarica. Quindi il testo si versa lì mentre arriva, e la
 * pagina lo trova scritto a metà invece di trovare «Sto lavorando…» per venti
 * secondi e poi tutto insieme. Insieme al testo vanno gli strumenti nel momento
 * in cui partono: l'attesa silenziosa di una ricerca dice cosa sta cercando.
 *
 * **Ogni quanto.** Non a ogni frammento: il modello ne produce decine al
 * secondo, e sarebbero decine di UPDATE. Ogni 250 ms il testo cresce di un
 * pezzo leggibile, e la pagina, che ricarica meno spesso, non perde niente.
 *
 * **La stessa riga dice di smettere.** «Ferma» porta la riga a `stopped`:
 * trovarla cambiata è il segnale, senza una seconda strada (una chiave in
 * cache, un segnale) da ricordarsi di pulire.
 *
 * Portato da Personal Ticketing (`App\AI\Assistant\TurnStream`).
 */
class TurnStream
{
    /** Quanto testo si accumula prima di riscriverlo nella riga, in secondi. */
    private const FLUSH_EVERY = 0.25;

    private string $text = '';

    /**
     * I passaggi da mostrare: quelli finiti con il loro esito, più quello in
     * corso marcato `running`.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $steps = [];

    private float $lastFlush = 0.0;

    public function __construct(private readonly int $messageId) {}

    /** Un frammento di testo appena prodotto dal modello. */
    public function token(string $fragment): void
    {
        $this->text .= $fragment;

        $this->flush();
    }

    /** Il modello ha appena messo mano a uno strumento. */
    public function tool(string $name): void
    {
        $this->steps[] = ['tool' => $name, 'summary' => null, 'running' => true];

        // Subito: un chip che compare tardi non racconta più l'attesa che sta
        // coprendo.
        $this->flush(force: true);
    }

    /**
     * Gli strumenti di questo giro hanno finito: i chip prendono il loro esito.
     *
     * @param  array<int, array{tool: string, summary: ?string}>  $steps
     */
    public function steps(array $steps): void
    {
        $this->steps = $steps;

        $this->flush(force: true);
    }

    /** Quello che era stato scritto fin qui. */
    public function text(): string
    {
        return $this->text;
    }

    /**
     * @throws TurnStopped se la riga non aspetta più questa risposta
     */
    private function flush(bool $force = false): void
    {
        $now = microtime(true);

        if (! $force && ($now - $this->lastFlush) < self::FLUSH_EVERY) {
            return;
        }

        $this->lastFlush = $now;

        // Prima si chiede se ha ancora senso scrivere, poi si scrive: al
        // contrario, un turno fermato si riscriverebbe addosso alla risposta
        // interrotta che la persona sta già leggendo. Il conteggio delle righe
        // aggiornate non basta come segnale: MySQL conta solo quelle cambiate,
        // e una scrittura identica alla precedente risponderebbe zero.
        $riga = AssistantMessage::acrossAllUsers()
            ->whereKey($this->messageId)
            ->where('status', 'pending');

        if (! (clone $riga)->exists()) {
            throw new TurnStopped;
        }

        $riga->update([
            'content' => $this->text !== '' ? $this->text : null,
            // Scritto a mano: il query builder non applica i cast del modello.
            'steps' => json_encode($this->steps),
        ]);
    }
}
