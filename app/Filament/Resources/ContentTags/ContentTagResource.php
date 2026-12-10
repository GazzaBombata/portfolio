<?php

namespace App\Filament\Resources\ContentTags;

use App\Filament\Resources\ContentTags\Pages\ManageContentTags;
use App\Models\ContentTag;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/** La rubrica dei tag di LinkedIn. Vedi App\Content\Mentions. */
class ContentTagResource extends Resource
{
    protected static ?string $model = ContentTag::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAtSymbol;

    protected static string|\UnitEnum|null $navigationGroup = 'Contenuti';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Rubrica dei tag';

    protected static ?string $modelLabel = 'tag';

    protected static ?string $pluralModelLabel = 'tag';

    protected static ?string $slug = 'contenuti/tag';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('handle')->label('Nel testo')->required()->maxLength(120)->prefix('@')
                ->placeholder('Stefano Brambilla')
                ->helperText('Come lo scrivi nel post, dopo la chiocciola. Maiuscole e minuscole non contano.')
                ->dehydrateStateUsing(fn (string $state): string => ltrim(trim($state), '@'))
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('user_id', auth()->id())),
            TextInput::make('linkedin_name')->label('Nome su LinkedIn')->required()->maxLength(160)
                ->helperText('Esattamente come compare su LinkedIn: per un\'azienda il nome intero, altrimenti il tag non si crea.'),
            TextInput::make('urn')->label('Identificativo LinkedIn')->required()->maxLength(160)->columnSpanFull()
                ->placeholder('urn:li:fsd_profile:ACoAAA… oppure 12345')
                ->helperText('Persona: dal profilo, sorgente della pagina, cerca «fsd_profile:» e incolla tutto l\'urn. Azienda: il numero nell\'indirizzo della pagina di amministrazione, oppure «fsd_company:» nel sorgente.')
                ->rules([fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (ContentTag::normalizeUrn((string) $value) === null) {
                        $fail('Identificativo non riconosciuto. Va bene un urn di persona o di azienda, o il numero di un\'azienda.');
                    }
                }])
                ->dehydrateStateUsing(fn (string $state): string => ContentTag::normalizeUrn($state) ?? $state),
            TextInput::make('profile_url')->label('Link al profilo o alla pagina')->url()->maxLength(500)->columnSpanFull(),
            TextInput::make('notes')->label('Note')->maxLength(255)->columnSpanFull()
                ->placeholder('Segretario di Fedespedi'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('handle')
            ->columns([
                TextColumn::make('handle')->label('Nel testo')->formatStateUsing(fn (string $state): string => '@'.$state)->searchable()->sortable(),
                TextColumn::make('linkedin_name')->label('Nome su LinkedIn')->searchable()
                    ->url(fn (ContentTag $record): ?string => $record->profile_url, shouldOpenInNewTab: true),
                TextColumn::make('urn')->label('Tipo')
                    ->formatStateUsing(fn (string $state): string => str_starts_with($state, 'urn:li:organization:') ? 'Azienda' : 'Persona'),
                TextColumn::make('notes')->label('Note')->toggleable()->wrap(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageContentTags::route('/')];
    }
}
