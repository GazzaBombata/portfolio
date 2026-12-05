<?php

namespace App\Assistant;

use Illuminate\Support\Str;

/**
 * Una risposta dell'assistente, come HTML per la bolla della chat.
 *
 * Oltre al markdown normale, ogni tabella e ogni blocco di codice prendono il
 * loro pulsante «Copia». Quello che si incolla altrove di solito è un pezzo
 * della risposta, non tutta: le righe di un riepilogo su un foglio di calcolo,
 * un messaggio da mandare a qualcuno.
 *
 * I pulsanti si aggiungono qui, lato server, e non con uno script dopo il
 * disegno: mentre la risposta si scrive Livewire ridisegna la bolla a ogni
 * ricarica, e quello che uno script avesse aggiunto al DOM sparirebbe.
 *
 * Sostituire le stringhe è sicuro perché `html_input => strip` impedisce al
 * modello di scrivere HTML: ogni `<table>` e ogni `<pre>` del risultato viene
 * dal convertitore, e dentro un blocco di codice `<` è già convertito.
 *
 * Portato da Personal Ticketing (`App\Support\ChatMarkdown`, commit 61381dc).
 */
final class ChatMarkdown
{
    public static function render(?string $markdown): string
    {
        $html = Str::markdown($markdown ?? '', [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        $html = str_replace(
            ['<table>', '</table>'],
            ['<div class="ga-blk ga-blk--table">'.self::button('table', 'Copia tabella').'<div class="ga-blk-scroll"><table>', '</table></div></div>'],
            $html,
        );

        // Nell'output CommonMark <pre> non ha mai attributi: la classe del
        // linguaggio sta sul <code> interno.
        return str_replace(
            ['<pre>', '</pre>'],
            ['<div class="ga-blk ga-blk--pre">'.self::button('pre', 'Copia').'<pre>', '</pre></div>'],
            $html,
        );
    }

    private static function button(string $kind, string $label): string
    {
        return '<button type="button" class="ga-blk-copy" data-copy="'.$kind.'" x-data="{ done: false }"'
            .' x-on:click="gaCopyBlock($el).then(ok => { if (ok) { done = true; setTimeout(() => done = false, 1500) } })"'
            .' title="'.$label.'">'
            .'<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M15.988 3.012A2.25 2.25 0 0 1 18 5.25v6.5A2.25 2.25 0 0 1 15.75 14H13.5v-3.379a3 3 0 0 0-.879-2.121l-3.12-3.121a3 3 0 0 0-1.402-.791 2.252 2.252 0 0 1 1.913-1.576A2.25 2.25 0 0 1 12.25 1h1.5a2.25 2.25 0 0 1 2.238 2.012ZM11.5 3.25a.75.75 0 0 1 .75-.75h1.5a.75.75 0 0 1 .75.75v.25h-3v-.25Z" clip-rule="evenodd"/><path d="M3.5 6A1.5 1.5 0 0 0 2 7.5v9A1.5 1.5 0 0 0 3.5 18h7a1.5 1.5 0 0 0 1.5-1.5v-5.879a1.5 1.5 0 0 0-.44-1.06L8.44 6.439A1.5 1.5 0 0 0 7.378 6H3.5Z"/></svg>'
            .'<span x-text="done ? \'Copiato\' : \''.$label.'\'">'.$label.'</span>'
            .'</button>';
    }
}
