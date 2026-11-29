<?php

use App\Assistant\ChatMarkdown;

/*
| Le risposte dell'assistente come le vede chi le legge.
|
| Portato da Personal Ticketing, dove è nato da un timesheet scritto con le
| tabulazioni: in markdown a capo e tab diventano spazi, e in chat compariva
| come un blocco unico. Qui vale per cinque giorni di pasti o un confronto fra
| categorie di spesa: ogni tabella e ogni blocco hanno il loro «Copia».
*/

it('mette una tabella in un riquadro che scorre, con il suo pulsante di copia', function () {
    $html = ChatMarkdown::render("Ecco:\n\n| Giorno | Kcal |\n|---|---|\n| lunedì | 2100 |\n| sabato | |\n");

    expect($html)
        ->toContain('<div class="ga-blk ga-blk--table">')
        ->toContain('data-copy="table"')
        ->toContain('Copia tabella')
        ->toContain('<div class="ga-blk-scroll"><table>')
        ->toContain('</table></div></div>')
        ->toContain('<td>sabato</td>');
});

it('dà a ogni blocco di codice il suo pulsante di copia', function () {
    $html = ChatMarkdown::render("Il messaggio:\n\n```text\nCiao, ci vediamo giovedì.\n```\n\nE il comando:\n\n```bash\nsail artisan test\n```\n");

    expect(substr_count($html, 'data-copy="pre"'))->toBe(2)
        ->and($html)->toContain('<code class="language-text">Ciao, ci vediamo giovedì.')
        ->and($html)->toContain('<code class="language-bash">sail artisan test');
});

it('lascia stare le risposte normali', function () {
    $html = ChatMarkdown::render("Due cose:\n\n- prima\n- seconda\n");

    expect($html)->not->toContain('ga-blk')
        ->and($html)->toContain('<li>prima</li>');
});

it('toglie l\'HTML scritto dal modello, tabelle comprese', function () {
    /*
     * I pulsanti si aggiungono sostituendo `<table>` e `<pre>` nel risultato:
     * è sicuro solo finché quei tag vengono tutti dal convertitore. Senza
     * `html_input => strip` una risposta potrebbe scriverli lei, e con loro
     * qualunque altra cosa.
     */
    $html = ChatMarkdown::render("<table><tr><td>x</td></tr></table>\n\n<script>alert(1)</script>\n\n<img src=x onerror=alert(1)>");

    expect($html)->not->toContain('<script')
        ->and($html)->not->toContain('<img')
        ->and($html)->not->toContain('ga-blk');
});

it('tiene come testo l\'HTML scritto dentro un blocco di codice', function () {
    $html = ChatMarkdown::render("```html\n<table><script>x</script></table>\n```");

    expect(substr_count($html, 'ga-blk--table'))->toBe(0)
        ->and($html)->toContain('&lt;table&gt;&lt;script&gt;');
});
