<?php

namespace App\Console\Commands;

use App\Content\Channel;
use App\Content\LinkedIn;
use App\Content\PostStatus;
use App\Models\ContentPost;
use App\Models\ContentPostChannel;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Pubblica su LinkedIn i post programmati arrivati alla loro ora.
 *
 * Solo quelli con la pubblicazione automatica accesa sul canale: un post
 * programmato senza quella spunta resta un promemoria, e lo pubblica una
 * persona.
 */
class PublishDueContent extends Command
{
    protected $signature = 'content:publish-due';

    protected $description = 'Pubblica su LinkedIn i post programmati con la pubblicazione automatica';

    public function handle(LinkedIn $linkedIn): int
    {
        $utenti = ContentPostChannel::acrossAllUsers()
            ->where('channel', Channel::LinkedInPost)
            ->where('auto_publish', true)
            ->whereNull('external_id')
            ->distinct()
            ->pluck('user_id');

        foreach (User::query()->whereIn('id', $utenti)->get() as $user) {
            Auth::setUser($user);

            try {
                $dovuti = ContentPost::query()
                    ->where('status', PostStatus::Scheduled)
                    ->where('planned_for', '<=', now())
                    ->whereHas('channels', fn ($q) => $q->where('channel', Channel::LinkedInPost)->where('auto_publish', true)->whereNull('external_id'))
                    ->get();

                foreach ($dovuti as $post) {
                    try {
                        $canale = $linkedIn->publish($post);
                        $this->info("Pubblicato: {$post->title} → {$canale->url}");
                    } catch (Throwable $e) {
                        // L'errore resta sul canale; il giro dopo non riprova da solo
                        // finché qualcuno non lo guarda, per non pubblicare due volte.
                        $post->channels()->where('channel', Channel::LinkedInPost)->update([
                            'auto_publish' => false,
                            'last_error' => mb_substr($e->getMessage(), 0, 500),
                        ]);
                        $this->error("Non pubblicato: {$post->title}: {$e->getMessage()}");
                    }
                }
            } finally {
                Auth::forgetGuards();
            }
        }

        return self::SUCCESS;
    }
}
