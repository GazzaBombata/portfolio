<?php

namespace App\Console\Commands;

use App\Content\PostStatus;
use App\Models\ContentPost;
use App\Models\ContentProfile;
use App\Models\User;
use App\Notifications\ContentCadenceReminder;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;

/**
 * Avvisa quando la settimana prossima ha meno uscite programmate dell'obiettivo.
 *
 * Sostituisce i due solleciti settimanali che faceva Scaling Tales. Parte solo
 * per chi ha già usato la board, e solo se manca qualcosa: un promemoria che
 * arriva anche quando è tutto a posto insegna a ignorarlo.
 */
class RemindContentCadence extends Command
{
    protected $signature = 'content:remind-cadence';

    protected $description = 'Avvisa se la settimana prossima ha poche uscite programmate';

    public function handle(): int
    {
        $inizio = CarbonImmutable::now()->startOfWeek()->addWeek();

        $utenti = ContentPost::acrossAllUsers()->distinct()->pluck('user_id');

        foreach (User::query()->whereIn('id', $utenti)->get() as $user) {
            Auth::setUser($user);

            try {
                $obiettivo = ContentProfile::current()->weekly_target;

                $programmati = ContentPost::query()
                    ->whereIn('status', [PostStatus::Scheduled, PostStatus::Published])
                    ->whereBetween('planned_for', [$inizio, $inizio->endOfWeek()])
                    ->count();

                $pronti = ContentPost::query()->whereIn('status', [PostStatus::Draft, PostStatus::Review])->count();
            } finally {
                Auth::forgetGuards();
            }

            if ($programmati < $obiettivo) {
                $user->notify(new ContentCadenceReminder($inizio, $programmati, $obiettivo, $pronti));
                $this->info("{$user->email}: {$programmati} uscite programmate, promemoria inviato.");
            }
        }

        return self::SUCCESS;
    }
}
