<?php

namespace App\Filament\Pages;

use App\Content\LinkedIn;
use App\Content\PersonalTicketing;
use App\Models\ContentAccount;
use App\Models\ContentProfile;
use BackedEnum;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Il profilo editoriale e i collegamenti esterni.
 *
 * Il profilo è il contesto fisso di ogni bozza: chi sei, per chi scrivi, con
 * che tono. Ogni modifica conserva la versione precedente.
 */
class ContentProfilePage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|\UnitEnum|null $navigationGroup = 'Contenuti';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Profilo editoriale';

    protected static ?string $title = 'Profilo editoriale';

    protected static ?string $slug = 'contenuti/profilo';

    protected string $view = 'filament.pages.content-profile';

    /** @var array<string, mixed> */
    public array $data = [];

    public function mount(): void
    {
        $profilo = ContentProfile::current();
        $this->form->fill(['body' => $profilo->body, 'pillars' => $profilo->pillarList()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->schema([
                TagsInput::make('pillars')->label('Pilastri editoriali')
                    ->helperText('I temi su cui si scrive. L\'assistente assegna ogni idea a uno di questi.'),
                Textarea::make('body')->label('Profilo')->rows(24)
                    ->helperText('Chi sei, obiettivo, posizionamento, pubblico, tono. È in Markdown e l\'assistente lo legge prima di ogni bozza: oltre 8.000 caratteri viene tagliato.'),
            ]),
        ]);
    }

    public function save(): void
    {
        $dati = $this->form->getState();
        ContentProfile::current()->update(['body' => $dati['body'], 'pillars' => array_values($dati['pillars'] ?? [])]);

        Notification::make()->success()->title('Profilo salvato')->send();
    }

    public function linkedInAccount(): ?ContentAccount
    {
        return LinkedIn::account();
    }

    public function linkedInConfigured(): bool
    {
        return LinkedIn::configured();
    }

    public function personalTicketingConfigured(): bool
    {
        return PersonalTicketing::configured();
    }

    public function disconnectLinkedIn(): void
    {
        LinkedIn::account()?->delete();
        Notification::make()->success()->title('LinkedIn scollegato')->send();
    }
}
