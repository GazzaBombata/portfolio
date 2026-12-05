<?php

use App\Models\AssistantMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

/*
 * Una tabella nella chat, su un telefono vero.
 *
 * Due cose che un test di feature non vede: che una tabella con una colonna di
 * descrizioni lunghe scorra dentro il suo riquadro invece di allargare la
 * pagina, e che «Copia tabella» metta negli appunti le colonne separate da tab
 * (quello che un foglio di calcolo capisce) e non il markdown.
 */
function chatConTabella(): User
{
    $user = User::factory()->create(['app_authentication_secret' => 'PROVA']);
    Auth::setUser($user);

    foreach ([
        ['user', 'Mi fai la settimana dei pasti?'],
        ['assistant', "Ecco la settimana:\n\n| Giorno | Kcal | Pasti |\n|---|---|---|\n"
            ."| lunedì 23 novembre 2026 | 2100 | Colazione con yogurt greco e avena, pranzo con riso basmati e pollo alla piastra, cena con salmone, patate al forno e zucchine grigliate. |\n"
            ."| domenica 29 novembre 2026 | | |\n\n"
            ."Il messaggio per il nutrizionista:\n\n```text\nCiao, ti mando il diario entro stasera.\n```"],
    ] as [$role, $content]) {
        AssistantMessage::create(['topic' => 'health', 'role' => $role, 'content' => $content, 'status' => 'done']);
    }

    return $user;
}

/** Sostituisce gli appunti con una scatola da cui rileggere cosa ci è finito. */
$clipboardSpy = <<<'JS'
(() => {
  window.__copied = [];
  navigator.clipboard.writeText = async (t) => { window.__copied.push({ plain: t }); };
  navigator.clipboard.write = async (items) => {
    for (const it of items) {
      window.__copied.push({
        plain: await (await it.getType('text/plain')).text(),
        html: await (await it.getType('text/html')).text(),
      });
    }
  };
  return 'ok';
})()
JS;

it('tiene una tabella larga dentro il suo riquadro sul telefono', function () {
    $this->actingAs(chatConTabella());

    foreach (['iPhoneSE', 'pixel8'] as $device) {
        $result = json_decode(visit('/admin/health-assistant')->on()->{$device}()->script(<<<'JS'
        (() => {
          const vw = document.documentElement.clientWidth;
          const box = document.querySelector('.ga-blk-scroll');
          return JSON.stringify({
            page: document.documentElement.scrollWidth > vw + 1,
            boxRight: box.getBoundingClientRect().right,
            vw,
          });
        })()
        JS), true);

        expect($result['page'])->toBeFalse("la pagina scorre di lato su {$device}")
            ->and($result['boxRight'])->toBeLessThanOrEqual($result['vw'] + 1);
    }
});

it('copia la tabella a colonne e il blocco come testo', function () use ($clipboardSpy) {
    $this->actingAs(chatConTabella());

    $page = visit('/admin/health-assistant');
    $page->script($clipboardSpy);
    $page->click('[data-copy="table"]')->assertSee('Copiato');
    $page->click('[data-copy="pre"]');
    $page->wait(0.3);

    $copied = json_decode($page->script('JSON.stringify(window.__copied)'), true);

    expect($copied)->toHaveCount(2);

    $rows = explode("\n", $copied[0]['plain']);
    expect($rows[0])->toBe("Giorno\tKcal\tPasti")
        ->and($rows[1])->toStartWith("lunedì 23 novembre 2026\t2100\tColazione")
        ->and($rows[2])->toBe("domenica 29 novembre 2026\t\t")
        ->and($copied[0]['html'])->toContain('<table')
        ->and($copied[1]['plain'])->toBe('Ciao, ti mando il diario entro stasera.');
});
