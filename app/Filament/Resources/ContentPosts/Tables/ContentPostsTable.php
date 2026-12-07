<?php

namespace App\Filament\Resources\ContentPosts\Tables;

use App\Content\Channel;
use App\Content\PostStatus;
use App\Models\ContentPost;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContentPostsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['channels', 'metrics']))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('coalesce(published_at, planned_for, created_at) desc'))
            ->columns([
                TextColumn::make('status')->label('Stato')->badge()
                    ->formatStateUsing(fn (PostStatus $state): string => $state->label())
                    ->color(fn (PostStatus $state): string => $state->color()),
                TextColumn::make('title')->label('Titolo')->searchable(['title', 'body'])->wrap()->limit(80),
                TextColumn::make('data')->label('Data')
                    ->state(fn (ContentPost $r) => $r->published_at ?? $r->planned_for)
                    ->dateTime('d/m/Y'),
                TextColumn::make('canali')->label('Canali')->badge()
                    ->state(fn (ContentPost $r): array => $r->channels->map(fn ($c): string => $c->channel->label())->all()),
                TextColumn::make('pillar')->label('Pilastro')->toggleable(),
                TextColumn::make('impressioni')->label('Impressioni')->numeric(thousandsSeparator: '.')
                    ->state(fn (ContentPost $r): ?int => $r->latestImpressions()),
                IconColumn::make('is_reference')->label('Rif.')->boolean()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Stato')->options(PostStatus::options())->multiple(),
                SelectFilter::make('canale')->label('Canale')->options(Channel::options())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $c) => $q->whereHas('channels', fn ($w) => $w->where('channel', $c)))),
                SelectFilter::make('mese')->label('Mese')
                    ->options(fn (): array => collect(range(0, 11))->mapWithKeys(fn (int $i): array => [now()->startOfMonth()->subMonths($i)->format('Y-m') => now()->startOfMonth()->subMonths($i)->translatedFormat('F Y')])->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $m) => $q->whereRaw("date_format(coalesce(published_at, planned_for), '%Y-%m') = ?", [$m]))),
                TernaryFilter::make('is_reference')->label('Di riferimento'),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }
}
