<?php

namespace App\Filament\Resources\ContentPosts\Pages;

use App\Content\Channel;
use App\Content\LinkedIn;
use App\Content\PostStatus;
use App\Filament\Resources\ContentPosts\ContentPostResource;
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
                ->modalDescription('Il post esce subito sul profilo LinkedIn collegato. Una pubblicazione non si annulla da qui.')
                ->visible(fn (ContentPost $record): bool => LinkedIn::account() !== null
                    && $record->channel(Channel::LinkedInPost)?->external_id === null
                    && filled($record->body))
                ->action(function (ContentPost $record): void {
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
}
