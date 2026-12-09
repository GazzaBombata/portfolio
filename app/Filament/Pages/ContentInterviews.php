<?php

namespace App\Filament\Pages;

use App\Assistant\Tools\Content\StartInterviewTool;
use App\Content\InterviewPackage;
use App\Models\ContentInterview;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/** Lo storico delle interviste: riassunto, impegni presi, idee nate. */
class ContentInterviews extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMicrophone;

    protected static string|\UnitEnum|null $navigationGroup = 'Contenuti';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Interviste';

    protected static ?string $title = 'Interviste';

    protected static ?string $slug = 'contenuti/interviste';

    protected string $view = 'filament.pages.content-interviews';

    /** L'intervista aperta più recente: è quella che si esporta e si importa. */
    public function openInterview(): ?ContentInterview
    {
        return ContentInterview::query()->whereNull('finished_at')->latest('started_at')->first();
    }

    /**
     * L'intervista fuori dal sito (InterviewPackage, InterviewImport): si apre
     * come dalla chat, si scarica il pacchetto quando gli spunti sono pronti,
     * si importa il file di ritorno. La chat del sito resta l'alternativa.
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('prepara')
                ->label('Prepara intervista esterna')
                ->icon(Heroicon::OutlinedPlay)
                ->requiresConfirmation()
                ->modalHeading('Preparare l\'intervista esterna')
                ->modalDescription('Apre l\'intervista di oggi e chiede gli spunti a Personal Ticketing. Le schede arrivano in qualche minuto: poi si scarica il pacchetto da caricare su ChatGPT o Claude.')
                ->action(function (): void {
                    $esito = app(StartInterviewTool::class)->run([]);

                    Notification::make()
                        ->title($esito->summary ?? 'Intervista aperta')
                        ->body($this->openInterview()?->digest_status === 'pending' ? 'Gli spunti arrivano fra qualche minuto: la pagina si aggiorna da sola.' : null)
                        ->success()
                        ->send();
                }),

            Action::make('scarica')
                ->label('Scarica pacchetto')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn (): bool => $this->openInterview() !== null)
                ->disabled(fn (): bool => $this->openInterview()?->digest_status === 'pending')
                ->tooltip(fn (): ?string => $this->openInterview()?->digest_status === 'pending' ? 'Gli spunti di Personal Ticketing sono ancora in preparazione' : null)
                ->action(function () {
                    $intervista = $this->openInterview();

                    if ($intervista === null) {
                        return null;
                    }

                    $testo = InterviewPackage::markdown($intervista);

                    return response()->streamDownload(
                        function () use ($testo): void {
                            echo $testo;
                        },
                        InterviewPackage::filename($intervista),
                        ['Content-Type' => 'text/markdown; charset=UTF-8'],
                    );
                }),

            Action::make('importa')
                ->label('Importa risultato')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->visible(fn (): bool => $this->openInterview() !== null)
                ->url(fn (): string => ContentInterviewImport::getUrl()),
        ];
    }

    /** @return Collection<int, ContentInterview> */
    public function interviews(): Collection
    {
        return ContentInterview::query()->with(['posts', 'sources'])->latest('started_at')->limit(52)->get();
    }
}
