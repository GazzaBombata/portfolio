<?php

namespace App\Notifications;

use App\Filament\Pages\ContentBoard;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ContentCadenceReminder extends Notification
{
    public function __construct(
        public readonly CarbonImmutable $weekStart,
        public readonly int $scheduled,
        public readonly int $target,
        public readonly int $drafts,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $settimana = $this->weekStart->format('d/m').'–'.$this->weekStart->endOfWeek()->format('d/m');

        return (new MailMessage)
            ->subject("Contenuti: {$this->scheduled} uscite programmate per la settimana {$settimana}")
            ->line("Per la settimana {$settimana} risultano {$this->scheduled} uscite programmate, contro un obiettivo di {$this->target}.")
            ->line($this->drafts > 0
                ? "Ci sono {$this->drafts} post fra bozze e revisione che si possono programmare."
                : 'Non ci sono bozze pronte: conviene fare l\'intervista della settimana.')
            ->action('Apri la board', ContentBoard::getUrl())
            ->salutation('Un saluto');
    }
}
