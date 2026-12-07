<?php

namespace App\Console\Commands;

use App\Content\SubstackFeed;
use App\Models\ContentProfile;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Gira per ogni persona che ha un feed Substack nel Profilo editoriale. Un
 * feed che non risponde non ferma gli altri.
 */
class SyncSubstackFeed extends Command
{
    protected $signature = 'content:sync-substack {--user= : Email di una sola persona}';

    protected $description = 'Abbina le uscite del feed Substack ai post della board';

    public function handle(SubstackFeed $feed): int
    {
        $utenti = ContentProfile::acrossAllUsers()->whereNotNull('substack_feed_url')->where('substack_feed_url', '!=', '')->pluck('user_id');

        $query = User::query()->whereIn('id', $utenti);

        if ($email = $this->option('user')) {
            $query->where('email', $email);
        }

        $persone = $query->get();

        if ($persone->isEmpty()) {
            $this->warn('Nessun feed Substack impostato nel Profilo editoriale.');

            return self::SUCCESS;
        }

        foreach ($persone as $user) {
            Auth::setUser($user);

            try {
                $esito = $feed->sync();
            } catch (Throwable $e) {
                $this->error("{$user->email}: {$e->getMessage()}");

                continue;
            } finally {
                Auth::forgetGuards();
            }

            $this->info("{$user->email}: abbinate ".count($esito['matched']).', senza scheda '.count($esito['unmatched']).'.');

            foreach ($esito['unmatched'] as $titolo) {
                $this->line("- {$titolo}");
            }
        }

        return self::SUCCESS;
    }
}
