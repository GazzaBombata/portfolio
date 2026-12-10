<?php

namespace App\Filament\Resources\ContentPosts\Pages;

use App\Content\Channel;
use App\Content\LinkedIn;
use App\Content\Mentions;
use App\Content\PostStatus;
use App\Filament\Resources\ContentPosts\ContentPostResource;
use App\Jobs\PublishToLinkedInJob;
use App\Models\ContentPost;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Throwable;

class EditContentPost extends EditRecord
{
    protected static string $resource = ContentPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pubblicaLinkedIn')
                ->label('Pubblica ora su LinkedIn')
                ->icon('heroicon-o-paper-airplane')
                ->color('primary')
                ->requiresConfirmation()
                ->modalDescription(fn (ContentPost $record): string => self::publishDescription($record))
                ->visible(fn (ContentPost $record): bool => LinkedIn::account() !== null
                    && $record->channel(Channel::LinkedInPost)?->external_id === null
                    && filled($record->body))
                ->action(function (ContentPost $record): void {
                    $media = LinkedIn::media($record);

                    if ($media !== null && LinkedIn::isVideo($media)) {
                        PublishToLinkedInJob::dispatch($record->user_id, $record->id);
                        Notification::make()->success()->title('Pubblicazione avviata')
                            ->body('Il video si carica in background e LinkedIn lo elabora: di solito serve un minuto. Ricaricando la pagina si vede il link, o l\'errore nella scheda Canali.')
                            ->persistent()->send();

                        return;
                    }

                    try {
                        $canale = app(LinkedIn::class)->publish($record);
                        Notification::make()->success()->title('Pubblicato su LinkedIn')->body($canale->url)->send();
                    } catch (Throwable $e) {
                        Notification::make()->danger()->title('Pubblicazione non riuscita')->body($e->getMessage())->persistent()->send();
                    }

                    $this->refreshFormData(['status', 'published_at']);
                }),

            // Per Substack e per quello che si pubblica a mano: si registra il link.
            Action::make('segnaPubblicato')
                ->label('Segna come pubblicato')
                ->icon('heroicon-o-check-circle')
                ->color('gray')
                ->schema([
                    Select::make('channel')->label('Canale')->options(Channel::options())->required()->native(false),
                    TextInput::make('url')->label('Link al post')->url()->required(),
                    DateTimePicker::make('published_at')->label('Pubblicato il')->default(now())->native(false)->required(),
                ])
                ->action(function (ContentPost $record, array $data): void {
                    $record->channels()->updateOrCreate(['channel' => $data['channel']], [
                        'user_id' => $record->user_id,
                        'url' => $data['url'],
                        'published_at' => $data['published_at'],
                    ]);
                    $record->update([
                        'status' => PostStatus::Published,
                        'published_at' => $record->published_at ?? $data['published_at'],
                    ]);
                    $this->refreshFormData(['status', 'published_at']);
                    Notification::make()->success()->title('Post segnato come pubblicato')->send();
                }),

            DeleteAction::make(),
        ];
    }

    /**
     * Dice prima del clic che cosa esce: un post ha un allegato solo su
     * LinkedIn, e gli altri restano qui senza che niente lo segnali.
     */
    private static function publishDescription(ContentPost $record): string
    {
        $testo = 'Il post esce subito sul profilo LinkedIn collegato. Una pubblicazione non si annulla da qui.';
        $tag = Mentions::render($record->bodyFor(Channel::LinkedInPost));

        if ($tag['missing'] !== []) {
            return 'Non si può pubblicare: '.implode(', ', $tag['missing']).' non '.(count($tag['missing']) === 1 ? 'ha' : 'hanno').' una voce nella Rubrica dei tag e su LinkedIn uscirebbe come testo semplice.';
        }

        if ($tag['resolved'] !== []) {
            $testo .= ' Diventano tag: @'.implode(', @', $tag['resolved']).'.';
        }
        $media = LinkedIn::media($record);
        $allegati = count($record->attachments ?? []);

        if ($media === null) {
            return $testo.($allegati > 0 ? ' Nessun allegato è un\'immagine o un video: esce solo il testo.' : '');
        }

        $testo .= ' Con il post esce '.(LinkedIn::isVideo($media) ? 'il video ' : 'l\'immagine ').basename($media).'.';

        return match (true) {
            $allegati === 2 => $testo.' L\'altro allegato resta solo nel pannello.',
            $allegati > 2 => $testo.' Gli altri '.($allegati - 1).' allegati restano solo nel pannello.',
            default => $testo,
        };
    }
}
