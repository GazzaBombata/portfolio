<?php

namespace App\Filament\Resources\PressArticles;

use App\Filament\Resources\PressArticles\Pages\ManagePressArticles;
use App\Models\PressArticle;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Gli articoli firmati su testate esterne, elencati in homepage. */
class PressArticleResource extends Resource
{
    protected static ?string $model = PressArticle::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|\UnitEnum|null $navigationGroup = 'Contenuti';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Articoli';

    protected static ?string $modelLabel = 'articolo';

    protected static ?string $pluralModelLabel = 'articoli';

    protected static ?string $slug = 'contenuti/articoli';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label('Titolo')->required()->maxLength(255)->columnSpanFull()
                ->helperText('Il titolo con cui è uscito sulla testata, che può essere diverso da quello consegnato.'),
            TextInput::make('outlet')->label('Testata')->required()->maxLength(120)->placeholder('Agenda Digitale'),
            DatePicker::make('published_at')->label('Data di pubblicazione')->required()->native(false)->displayFormat('d/m/Y'),
            TextInput::make('url')->label('Link')->required()->url()->maxLength(500)->columnSpanFull(),
            TextInput::make('coauthors')->label('Scritto con')->maxLength(255)->columnSpanFull()
                ->placeholder('Simone Ianniello'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('published_at', 'desc')
            ->columns([
                TextColumn::make('published_at')->label('Data')->date('d/m/Y')->sortable(),
                TextColumn::make('title')->label('Titolo')->searchable()->wrap()
                    ->url(fn (PressArticle $record): string => $record->url, shouldOpenInNewTab: true),
                TextColumn::make('outlet')->label('Testata')->sortable(),
                TextColumn::make('coauthors')->label('Scritto con')->toggleable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePressArticles::route('/')];
    }
}
