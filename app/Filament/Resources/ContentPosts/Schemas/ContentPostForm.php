<?php

namespace App\Filament\Resources\ContentPosts\Schemas;

use App\Content\Channel;
use App\Content\PostCheck;
use App\Content\PostStatus;
use App\Models\ContentPost;
use App\Models\ContentProfile;
use App\Models\ContentSource;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class ContentPostForm
{
    private static function checks(string $testo, ?ContentPost $post): HtmlString
    {
        if (trim($testo) === '') {
            return new HtmlString('');
        }

        $esiti = PostCheck::run($testo, $post);
        $parole = PostCheck::words($testo);

        if ($esiti === []) {
            return new HtmlString('<p style="font-size:.875rem;color:var(--success-600)">Controllo del testo: nessun problema, '.$parole.' parole.</p>');
        }

        $righe = collect($esiti)->map(fn (array $e): string => '<li style="color:'.($e['level'] === 'error' ? 'var(--danger-600)' : 'var(--warning-700)').'">'
            .($e['level'] === 'error' ? 'Da correggere: ' : 'Da guardare: ').e($e['message']).'</li>')->implode('');

        return new HtmlString('<div style="font-size:.875rem"><p style="font-weight:500">Controllo del testo, '.$parole.' parole</p><ul style="list-style:disc;padding-left:1.25rem">'.$righe.'</ul></div>');
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->columnSpanFull()->tabs([
                Tab::make('Testo')->schema([
                    TextInput::make('title')->label('Titolo')->required()->maxLength(250),
                    Grid::make(3)->schema([
                        Select::make('status')->label('Stato')->options(PostStatus::options())
                            ->default(PostStatus::Idea->value)->required()->native(false),
                        DateTimePicker::make('planned_for')->label('Data prevista')->native(false)
                            ->seconds(false)->displayFormat('d/m/Y H:i'),
                        Select::make('pillar')->label('Pilastro')->native(false)
                            ->options(fn (): array => collect(ContentProfile::current()->pillarList())->mapWithKeys(fn (string $p): array => [$p => $p])->all()),
                    ]),
                    Textarea::make('body')->label('Testo')->rows(18)->live(onBlur: true)
                        ->helperText('Il testo comune a tutti i canali. Una versione diversa per un canale si scrive nella scheda Canali.'),
                    // Si aggiorna quando si esce dal campo: a ogni tasto ricaricherebbe la pagina per niente.
                    Html::make(fn (Get $get, ?ContentPost $record): HtmlString => self::checks((string) $get('body'), $record)),
                    Textarea::make('notes')->label('Note e angolo')->rows(3),
                ]),

                Tab::make('Canali')->schema([
                    Repeater::make('channels')->label('')->relationship()
                        ->addActionLabel('Aggiungi canale')
                        ->schema([
                            Grid::make(3)->schema([
                                Select::make('channel')->label('Canale')->options(Channel::options())->required()->native(false)
                                    ->distinct(),
                                TextInput::make('url')->label('Link pubblicato')->url(),
                                DateTimePicker::make('published_at')->label('Pubblicato il')->native(false)->seconds(false),
                            ]),
                            Toggle::make('auto_publish')->label('Pubblica automaticamente alla data prevista')
                                ->helperText('Solo per i post LinkedIn. Senza questa spunta un post programmato resta un promemoria.'),
                            Textarea::make('body')->label('Testo adattato a questo canale')->rows(6)
                                ->placeholder('Vuoto: si usa il testo del post.'),
                            TextInput::make('last_error')->label('Ultimo errore di pubblicazione')->disabled()
                                ->visible(fn ($state): bool => filled($state)),
                        ]),
                ]),

                Tab::make('Fonti e allegati')->schema([
                    FileUpload::make('attachments')->label('Allegati')->multiple()->disk(config('content.disk'))
                        ->directory('content/uploads')->visibility('private')->downloadable()->reorderable(),
                    Repeater::make('sources')->label('Fonti')->relationship()->addActionLabel('Aggiungi fonte')
                        ->schema([
                            Grid::make(2)->schema([
                                Select::make('kind')->label('Tipo')->options(ContentSource::KINDS)->default('link')->required()->native(false),
                                TextInput::make('reference')->label('Link o riferimento'),
                            ]),
                            TextInput::make('title')->label('Titolo'),
                            Textarea::make('excerpt')->label('Estratto')->rows(3),
                        ]),
                ]),

                Tab::make('Statistiche')->schema([
                    Repeater::make('metrics')->label('')->relationship()->addActionLabel('Aggiungi rilevazione')
                        ->orderColumn(false)
                        ->schema([
                            Grid::make(3)->schema([
                                Select::make('channel')->label('Canale')->options(Channel::options())->default(Channel::LinkedInPost->value)->required()->native(false),
                                DatePicker::make('measured_on')->label('Rilevato il')->default(now())->required()->native(false),
                                TextInput::make('source')->label('Fonte')->default('manuale'),
                            ]),
                            Grid::make(5)->schema([
                                TextInput::make('impressions')->label('Impressioni')->numeric()->minValue(0),
                                TextInput::make('engagements')->label('Interazioni')->numeric()->minValue(0)
                                    ->helperText('Il totale dato da LinkedIn'),
                                TextInput::make('reactions')->label('Reazioni')->numeric()->minValue(0),
                                TextInput::make('comments')->label('Commenti')->numeric()->minValue(0),
                                TextInput::make('shares')->label('Condivisioni')->numeric()->minValue(0),
                            ]),
                        ]),
                ]),

                Tab::make('Archivio')->schema([
                    Section::make()->schema([
                        Toggle::make('is_public')->label('Mostra nell\'archivio pubblico')->default(true)
                            ->helperText('L\'archivio sul sito mostra i post pubblicati. Qui si toglie un post singolo.'),
                        Toggle::make('is_reference')->label('Post di riferimento')
                            ->helperText('L\'assistente lo legge come esempio di tono prima di scrivere una bozza.'),
                        DateTimePicker::make('published_at')->label('Data di pubblicazione')->native(false)->seconds(false),
                        TextInput::make('kind')->label('Tipo di contenuto')->placeholder('Es. Image + Text, long-form'),
                    ]),
                ]),
            ]),
        ]);
    }
}
