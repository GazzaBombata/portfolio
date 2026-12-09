<?php

namespace App\Filament\Pages;

use App\Content\InterviewImport;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;

/**
 * Riporta nel sito un'intervista fatta in un'altra chat (InterviewImport).
 *
 * Prima l'anteprima, poi la conferma: il file l'ha scritto un modello che non
 * vede la board, e quello che crea o cambia va letto prima che succeda.
 */
class ContentInterviewImport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Importa un\'intervista';

    protected static ?string $slug = 'contenuti/interviste/importa';

    protected string $view = 'filament.pages.content-interview-import';

    /** @var array<string, mixed> */
    public array $data = [];

    /** Il testo letto per l'anteprima: la conferma rilegge questo, non il form. */
    public ?string $raw = null;

    /** @var array{actions: array<int, string>, warnings: array<int, string>, errors: array<int, string>}|null */
    public ?array $plan = null;

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->schema([
                        FileUpload::make('file')
                            ->label('File JSON')
                            ->acceptedFileTypes(['application/json', 'text/plain'])
                            ->disk('local')
                            ->directory('interview-imports')
                            ->visibility('private')
                            ->helperText('Il file che la chat ha creato a fine intervista.'),

                        Textarea::make('testo')
                            ->label('Oppure incolla il JSON')
                            ->rows(10)
                            ->helperText('Va bene anche la risposta intera con il blocco di codice: il JSON si trova da solo.'),
                    ]),
            ])
            ->statePath('data');
    }

    public function preview(): void
    {
        $dati = $this->form->getState();
        $percorso = is_array($dati['file'] ?? null) ? reset($dati['file']) : ($dati['file'] ?? null);

        $raw = filled($percorso) ? (string) Storage::disk('local')->get($percorso) : (string) ($dati['testo'] ?? '');

        if (blank($raw)) {
            Notification::make()->title('Carica il file o incolla il JSON')->warning()->send();

            return;
        }

        $import = InterviewImport::plan($raw);

        $this->raw = $raw;
        $this->plan = ['actions' => $import->actions, 'warnings' => $import->warnings, 'errors' => $import->errors];
    }

    public function confirm(): void
    {
        if ($this->raw === null) {
            return;
        }

        // Si rilegge da capo: fra l'anteprima e la conferma la board può essere cambiata.
        $import = InterviewImport::plan($this->raw);

        if (! $import->ok()) {
            $this->plan = ['actions' => $import->actions, 'warnings' => $import->warnings, 'errors' => $import->errors];
            Notification::make()->title('Il file ha degli errori: niente è stato importato')->danger()->send();

            return;
        }

        $import->apply();

        Notification::make()
            ->title('Intervista importata')
            ->body(count($import->actions).' operazioni eseguite.')
            ->success()
            ->send();

        $this->redirect(ContentInterviews::getUrl());
    }

    public function resetPreview(): void
    {
        $this->raw = null;
        $this->plan = null;
    }
}
