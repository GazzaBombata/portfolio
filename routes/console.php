<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use Illuminate\Support\Facades\Schedule;

/*
| Il modulo contenuti. In produzione serve il cron di Laravel
| (`schedule:run` ogni minuto) attivo su Forge: vedi docs/deploy.md.
*/
// Solo i post con la pubblicazione automatica accesa sul canale LinkedIn.
Schedule::command('content:publish-due')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('content:sync-substack')->dailyAt('08:10');
// Il venerdì mattina c'è ancora tempo per programmare la settimana dopo.
Schedule::command('content:remind-cadence')->fridays()->at('09:00');
