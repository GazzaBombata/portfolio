<?php

namespace App\Console\Commands;

use App\Content\SubstackFeed;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;

class SyncSubstackFeed extends Command
{
    protected $signature = 'content:sync-substack {--user= : Email della persona; di norma chi possiede l\'archivio}';

    protected $description = 'Abbina le uscite del feed Substack ai post della board';

    public function handle(SubstackFeed $feed): int
    {
        $email = $this->option('user') ?: config('content.archive_owner_email');
        $user = $email ? User::query()->where('email', $email)->first() : null;

        if ($user === null) {
            $this->warn('Nessun utente: indica --user o CONTENT_ARCHIVE_OWNER_EMAIL.');

            return self::SUCCESS;
        }

        Auth::setUser($user);

        try {
            $esito = $feed->sync();
        } finally {
            Auth::forgetGuards();
        }

        $this->info('Abbinate: '.count($esito['matched']).'. Senza scheda: '.count($esito['unmatched']).'.');

        foreach ($esito['unmatched'] as $titolo) {
            $this->line("- {$titolo}");
        }

        return self::SUCCESS;
    }
}
