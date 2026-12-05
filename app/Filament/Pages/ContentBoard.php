<?php

namespace App\Filament\Pages;

use App\Content\PostStatus;
use App\Filament\Resources\ContentPosts\ContentPostResource;
use App\Models\ContentPost;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * La board dei post per stato, come la vista principale della board Notion.
 *
 * Scartati e pubblicati da più di trenta giorni non si vedono: la board serve
 * a capire cosa c'è da fare, l'archivio completo sta in «Tutti i post».
 */
class ContentBoard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedViewColumns;

    protected static string|\UnitEnum|null $navigationGroup = 'Contenuti';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Board';

    protected static ?string $title = 'Board dei contenuti';

    protected string $view = 'filament.pages.content-board';

    /** @return array<string, Collection<int, ContentPost>> */
    public function columns(): array
    {
        $posts = ContentPost::query()
            ->with('channels')
            ->where('status', '!=', PostStatus::Discarded)
            ->where(fn ($q) => $q->where('status', '!=', PostStatus::Published)->orWhere('published_at', '>=', now()->subDays(30)))
            ->orderByRaw('planned_for is null, planned_for')
            ->latest('updated_at')
            ->get();

        return collect(PostStatus::cases())
            ->reject(fn (PostStatus $s): bool => $s === PostStatus::Discarded)
            ->mapWithKeys(fn (PostStatus $s): array => [$s->value => $posts->where('status', $s)->values()])
            ->all();
    }

    /** Le uscite per settimana, per vedere subito dove si scende sotto l'obiettivo. */
    public function weeks(): array
    {
        return collect(range(0, 3))->map(function (int $i): array {
            $inizio = CarbonImmutable::now()->startOfWeek()->addWeeks($i);

            return [
                'label' => $inizio->format('d/m'),
                'count' => ContentPost::query()
                    ->whereIn('status', [PostStatus::Scheduled, PostStatus::Published])
                    ->whereBetween('planned_for', [$inizio, $inizio->endOfWeek()])
                    ->count(),
            ];
        })->all();
    }

    public function move(int $id, string $status): void
    {
        $nuovo = PostStatus::from($status);

        // Pubblicato si diventa con un link: dalla scheda del post, non spostando una carta.
        if ($nuovo === PostStatus::Published) {
            return;
        }

        ContentPost::query()->whereKey($id)->first()?->update(['status' => $nuovo]);
    }

    public function editUrl(ContentPost $post): string
    {
        return ContentPostResource::getUrl('edit', ['record' => $post]);
    }
}
