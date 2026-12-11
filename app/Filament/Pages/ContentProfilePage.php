<?php

namespace App\Filament\Pages;

use App\Content\LinkedIn;
use App\Content\PersonalTicketing;
use App\Models\ContentAccount;
use App\Models\ContentProfile;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * Il profilo editoriale e i collegamenti esterni.
 *
 * Il profilo è il contesto fisso di ogni bozza: chi sei, per chi scrivi, con
 * che tono. Ogni modifica conserva la versione precedente.
 *
 * Qui stanno anche le impostazioni del modulo. Nell'env restano solo i
 * segreti dell'applicazione (LinkedIn, S3); tutto ciò che è di una persona si
 * cambia da questa pagina.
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
        $this->form->fill([
            'body' => $profilo->body,
            'pillars' => $profilo->pillarList(),
            'substack_feed_url' => $profilo->substack_feed_url,
            'personal_ticketing_url' => $profilo->personal_ticketing_url,
            // Il token non torna mai nel browser: il campo vuoto vuol dire «tieni quello salvato».
            'personal_ticketing_token' => null,
            'public_archive' => $profilo->public_archive,
            'archive_featured' => $profilo->archive_featured,
            'weekly_target' => $profilo->weekly_target,
        ]);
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
            Section::make('Pubblicazione')->columns(2)->schema([
                TextInput::make('weekly_target')->label('Uscite a settimana')->integer()->minValue(0)->maxValue(20)->required()
                    ->helperText('Sotto questo numero, il venerdì arriva il promemoria per la settimana dopo.'),
                TextInput::make('substack_feed_url')->label('Feed RSS di Substack')->url()->maxLength(255)
                    ->placeholder('https://nome.substack.com/feed')
                    ->helperText('Da qui si prendono ogni mattina i link delle newsletter uscite. Vuoto: niente abbinamento.'),
            ]),
            Section::make('Archivio pubblico')->columns(2)->schema([
                Toggle::make('public_archive')->label('Pubblica l\'archivio su /contenuti')
                    ->helperText('Mostra i post pubblicati e segnati come pubblici. Può averlo acceso una sola persona.'),
                TextInput::make('archive_featured')->label('Post in primo piano')->integer()->minValue(0)->maxValue(30)->required()
                    ->helperText('Quanti dei più letti stanno in alto.'),
            ]),
            Section::make('Personal Ticketing')->columns(2)->schema([
                TextInput::make('personal_ticketing_url')->label('Indirizzo')->url()->maxLength(255)
                    ->placeholder('https://osagent.eu'),
                TextInput::make('personal_ticketing_token')->label('Token')->password()->revealable()->maxLength(500)
                    ->helperText(fn (): string => ContentProfile::current()->personalTicketingReady()
                        ? 'Salvato. Lascia vuoto per tenerlo, scrivine uno nuovo per sostituirlo.'
                        : 'Generato in Personal Ticketing con il solo permesso content:read. Si salva cifrato.'),
            ]),
        ]);
    }

    public function save(): void
    {
        $dati = $this->form->getState();
        $profilo = ContentProfile::current();

        if ($dati['public_archive'] && ContentProfile::acrossAllUsers()->where('public_archive', true)->whereKeyNot($profilo->getKey())->exists()) {
            throw ValidationException::withMessages([
                'data.public_archive' => 'L\'archivio pubblico è già acceso da un\'altra persona. Va spento dal suo profilo.',
            ]);
        }

        $valori = [
            'body' => $dati['body'],
            'pillars' => array_values($dati['pillars'] ?? []),
            'substack_feed_url' => $dati['substack_feed_url'] ?: null,
            'personal_ticketing_url' => $dati['personal_ticketing_url'] ?: null,
            'public_archive' => (bool) $dati['public_archive'],
            'archive_featured' => (int) $dati['archive_featured'],
            'weekly_target' => (int) $dati['weekly_target'],
        ];

        if (filled($dati['personal_ticketing_token'])) {
            $valori['personal_ticketing_token'] = trim($dati['personal_ticketing_token']);
        }

        $profilo->update($valori);
        $this->form->fill([...$this->data, 'personal_ticketing_token' => null]);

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

    public function forgetPersonalTicketingToken(): void
    {
        ContentProfile::current()->update(['personal_ticketing_token' => null]);
        Notification::make()->success()->title('Token di Personal Ticketing rimosso')->send();
    }

    /** The token just made: shown once, then gone with the next request. */
    public ?string $newMcpToken = null;

    public function mcpTokenCreatedAt(): ?CarbonInterface
    {
        return ContentProfile::current()->mcp_token_created_at;
    }

    public function issueMcpToken(): void
    {
        $this->newMcpToken = ContentProfile::current()->issueMcpToken();
    }

    public function revokeMcpToken(): void
    {
        ContentProfile::current()->revokeMcpToken();
        $this->newMcpToken = null;
        Notification::make()->success()->title('Token del server MCP revocato')->send();
    }

    public function disconnectLinkedIn(): void
    {
        LinkedIn::account()?->delete();
        Notification::make()->success()->title('LinkedIn scollegato')->send();
    }
}
