<?php

namespace App\Assistant;

use RuntimeException;

/**
 * Il turno è stato fermato mentre lo si stava scrivendo: chi guardava ha premuto
 * «Ferma», e la riga che si stava riempiendo non è più `pending`.
 *
 * Non è un errore. Quello che era già stato scritto resta, e vale come risposta
 * interrotta.
 */
class TurnStopped extends RuntimeException
{
    /**
     * Il testo già uscito, **dopo** il controllo sulle scritture dichiarate.
     *
     * Salvare il testo grezzo dello stream vorrebbe dire che premere «Ferma» al
     * momento giusto lascia a schermo un «l'ho registrato» mai successo, che al
     * turno dopo il modello rilegge nella storia e conferma. Null quando lo stop
     * arriva prima che il runner abbia potuto guardare: lì vale il testo che ha
     * in mano lo stream.
     */
    public ?string $checked = null;

    /**
     * Gli strumenti eseguiti fino allo stop, con il loro esito.
     *
     * @var array<int, array{tool: string, summary: ?string}>|null
     */
    public ?array $steps = null;

    /**
     * @param  array<int, array{tool: string, summary: ?string}>  $steps
     */
    public function withChecked(?string $content, array $steps): self
    {
        $this->checked = $content;
        $this->steps = $steps;

        return $this;
    }
}
