<?php

namespace App\Console\Commands;

use App\Content\Channel;
use App\Content\NotionExport;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;

/**
 * Importa l'export della board Notion «Content Pipeline» tenuta con Scaling Tales.
 *
 * Si può rilanciare: ogni scheda si riconosce dal nome del suo file, quindi
 * una seconda passata aggiorna invece di duplicare. Serve perché nel periodo
 * di sviluppo la board Notion resta in uso.
 */
class ImportNotionContent extends Command
{
    protected $signature = 'content:import-notion
        {path : Lo zip dell\'export o la cartella già estratta}
        {--user= : L\'email della persona a cui appartengono i post}';

    protected $description = 'Importa post, profilo editoriale e statistiche dall\'export di Notion';

    public function handle(NotionExport $export): int
    {
        $user = User::query()->where('email', $this->option('user'))->first();

        if ($user === null) {
            $this->error('Indica con --user l\'email di un utente esistente.');

            return self::FAILURE;
        }

        Auth::setUser($user);

        try {
            $esito = $export->import((string) $this->argument('path'));
        } finally {
            Auth::forgetGuards();
        }

        $this->info("Post importati: {$esito['posts']} (nuovi {$esito['created']}, aggiornati ".($esito['posts'] - $esito['created']).').');
        $this->line("Allegati copiati: {$esito['attachments']}.");
        $this->line("Statistiche lette dall'analisi: {$esito['metrics']}. Post di riferimento: {$esito['references']}.");
        $this->line('Profilo editoriale: '.($esito['profile'] ? 'aggiornato' : 'pagine non trovate').'.');

        foreach ($esito['warnings'] as $avviso) {
            $this->warn($avviso);
        }

        $this->line('Canali: '.collect($esito['channels'])->map(fn (int $n, string $c): string => Channel::from($c)->label().' '.$n)->implode(', '));

        return self::SUCCESS;
    }
}
