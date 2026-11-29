<?php

namespace App\Filament\Pages;

use App\Content\PostStatus;
use App\Filament\Resources\ContentPosts\ContentPostResource;
use App\Models\ContentPost;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Il calendario delle uscite, una riga per settimana. */
class ContentCalendar extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|\UnitEnum|null $navigationGroup = 'Contenuti';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Calendario';

    protected static ?string $title = 'Calendario delle uscite';

    protected string $view = 'filament.pages.content-calendar';

    public int $offset = 0;

    public function shift(int $settimane): void
    {
        $this->offset += $settimane;
    }

    /** @return array<int, array{start: CarbonImmutable, days: array<int, array{date: CarbonImmutable, posts: mixed}>, count: int}> */
    public function weeks(): array
    {
        $inizio = CarbonImmutable::now()->startOfWeek()->addWeeks($this->offset - 1);
        $fine = $inizio->addWeeks(6)->subSecond();

        $posts = ContentPost::query()
            ->whereIn('status', [PostStatus::Draft, PostStatus::Review, PostStatus::Scheduled, PostStatus::Published])
            ->whereRaw('coalesce(published_at, planned_for) between ? and ?', [$inizio, $fine])
            ->get()
            ->groupBy(fn (ContentPost $p): string => ($p->published_at ?? $p->planned_for)->toDateString());

        return collect(range(0, 5))->map(function (int $w) use ($inizio, $posts): array {
            $start = $inizio->addWeeks($w);
            $giorni = collect(range(0, 6))->map(fn (int $d): array => [
                'date' => $start->addDays($d),
                'posts' => $posts->get($start->addDays($d)->toDateString(), collect()),
            ])->all();

            $uscite = collect($giorni)->sum(fn (array $g): int => $g['posts']
                ->filter(fn (ContentPost $p): bool => in_array($p->status, [PostStatus::Scheduled, PostStatus::Published], true))->count());

            return ['start' => $start, 'days' => $giorni, 'count' => $uscite];
        })->all();
    }

    public function editUrl(ContentPost $post): string
    {
        return ContentPostResource::getUrl('edit', ['record' => $post]);
    }
}
