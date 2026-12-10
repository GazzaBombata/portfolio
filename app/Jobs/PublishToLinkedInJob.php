<?php

namespace App\Jobs;

use App\Content\Channel;
use App\Content\LinkedIn;
use App\Models\ContentPost;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * «Pubblica ora» per un post con un video.
 *
 * Caricare il video e aspettare che LinkedIn lo elabori dura anche minuti, più
 * di quanto una richiesta del pannello possa restare aperta. Un tentativo solo
 * e un lucchetto sul post: un secondo giro partito mentre il primo aspetta
 * l'elaborazione pubblicherebbe lo stesso post due volte. L'esito resta sul
 * canale: il link se è uscito, l'errore se no.
 */
class PublishToLinkedInJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 290;

    public function __construct(
        public readonly int $userId,
        public readonly int $postId,
    ) {}

    public function handle(LinkedIn $linkedIn): void
    {
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        $lucchetto = Cache::lock('linkedin-publish-'.$this->postId, 600);

        if (! $lucchetto->get()) {
            return;
        }

        $prima = Auth::user();
        Auth::setUser($user);

        try {
            $post = ContentPost::query()->find($this->postId);

            if ($post === null || $post->channel(Channel::LinkedInPost)?->external_id !== null) {
                return;
            }

            try {
                $linkedIn->publish($post);
            } catch (Throwable $e) {
                $post->channels()->where('channel', Channel::LinkedInPost)
                    ->update(['last_error' => mb_substr($e->getMessage(), 0, 500)]);
            }
        } finally {
            $prima !== null ? Auth::setUser($prima) : Auth::forgetGuards();
            $lucchetto->release();
        }
    }
}
