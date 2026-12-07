<?php

namespace App\Filament\Pages;

use App\Models\ContentInterview;
use BackedEnum;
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

    /** @return Collection<int, ContentInterview> */
    public function interviews(): Collection
    {
        return ContentInterview::query()->with(['posts', 'sources'])->latest('started_at')->limit(52)->get();
    }
}
