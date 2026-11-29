<?php

namespace App\Assistant\Tools\Content;

use App\Assistant\Tool;
use App\Assistant\ToolResult;
use App\Content\PostStatus;
use App\Models\ContentPost;

class SearchPostsTool implements Tool
{
    private const LIMIT = 30;

    public function name(): string
    {
        return 'cerca_post';
    }

    public function description(): string
    {
        return 'Cerca i post per stato, testo o periodo. Restituisce id, stato, date e titolo, non il testo: per leggerlo usa leggi_post.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'stato' => ['type' => ['string', 'null'], 'enum' => [...array_map(fn (PostStatus $s): string => $s->value, PostStatus::cases()), null]],
                'testo' => ['type' => ['string', 'null'], 'description' => 'Parole da cercare nel titolo o nel testo'],
                'dal' => ['type' => ['string', 'null'], 'description' => 'AAAA-MM-GG'],
                'al' => ['type' => ['string', 'null'], 'description' => 'AAAA-MM-GG'],
            ],
        ];
    }

    public function run(array $input): ToolResult
    {
        $query = ContentPost::query()
            ->when($input['stato'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($input['testo'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->where('title', 'like', "%{$t}%")->orWhere('body', 'like', "%{$t}%")))
            ->when($input['dal'] ?? null, fn ($q, $d) => $q->whereRaw('coalesce(published_at, planned_for, created_at) >= ?', [$d]))
            ->when($input['al'] ?? null, fn ($q, $d) => $q->whereRaw('coalesce(published_at, planned_for, created_at) <= ?', [$d.' 23:59:59']));

        $totale = (clone $query)->count();
        $posts = $query->orderByRaw('coalesce(published_at, planned_for, created_at) desc')->limit(self::LIMIT)->get();

        if ($posts->isEmpty()) {
            return ToolResult::ok('Nessun post trovato.', 'Nessun post');
        }

        $righe = $posts->map(fn (ContentPost $p): string => "- id {$p->id} · {$p->status->label()} · "
            .($p->published_at?->format('d/m/Y') ?? $p->planned_for?->format('d/m/Y H:i') ?? 'senza data')
            .($p->pillar ? " · {$p->pillar}" : '')." · {$p->title}");

        // Un campione spacciato per l'insieme è il modo in cui nasce un conto sbagliato.
        $testa = $totale > self::LIMIT ? "Trovati {$totale} post, ne mostro i ".self::LIMIT." più recenti:\n" : "Trovati {$totale} post:\n";

        return ToolResult::ok($testa.$righe->implode("\n"), "{$totale} post");
    }
}
