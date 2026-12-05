<?php

namespace App\Filament\Resources\ContentPosts\Pages;

use App\Content\MetricsImport;
use App\Filament\Resources\ContentPosts\ContentPostResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;

class ListContentPosts extends ListRecords
{
    protected static string $resource = ContentPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('importaStatistiche')
                ->label('Importa statistiche')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->modalDescription('L\'export delle statistiche scaricato da LinkedIn (file XLSX, così com\'è), oppure un CSV con il link del post e le colonne impressioni, interazioni, reazioni, commenti, condivisioni, data di pubblicazione. I post si abbinano per link o, se il link non torna, per data.')
                ->schema([
                    FileUpload::make('file')->label('Export XLSX o CSV')->disk('local')->directory('content-imports')
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'text/plain', 'application/vnd.ms-excel'])->required(),
                ])
                ->action(function (array $data): void {
                    $path = Storage::disk('local')->path($data['file']);
                    $esito = app(MetricsImport::class)->import($path);
                    Storage::disk('local')->delete($data['file']);

                    Notification::make()
                        ->title("Statistiche importate per {$esito['imported']} post")
                        ->body($esito['unmatched'] === [] ? null : count($esito['unmatched']).' righe senza post corrispondente: '.implode(', ', array_slice($esito['unmatched'], 0, 5)))
                        ->{$esito['unmatched'] === [] ? 'success' : 'warning'}()
                        ->persistent()
                        ->send();
                }),
            CreateAction::make()->label('Nuovo post'),
        ];
    }
}
