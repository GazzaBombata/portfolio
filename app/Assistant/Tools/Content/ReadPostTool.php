<?php

namespace App\Assistant\Tools\Content;

use App\Assistant\Tool;
use App\Assistant\ToolResult;
use App\Models\ContentPost;

class ReadPostTool implements Tool
{
    public function name(): string
    {
        return 'leggi_post';
    }

    public function description(): string
    {
        return 'Legge un post per intero: testo, note, versioni per canale, fonti e statistiche.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['post_id' => ['type' => 'integer']],
            'required' => ['post_id'],
        ];
    }

    public function run(array $input): ToolResult
    {
        $post = ContentPost::query()->with(['channels', 'sources', 'metrics'])->find($input['post_id']);

        if ($post === null) {
            return ToolResult::error("Nessun post con id {$input['post_id']}.");
        }

        $righe = [
            "Post {$post->id}: {$post->title}",
            'Stato: '.$post->status->label().($post->pillar ? " · Pilastro: {$post->pillar}" : '').($post->kind ? " · Tipo: {$post->kind}" : ''),
            'Data prevista: '.($post->planned_for?->format('d/m/Y H:i') ?? '—').' · Pubblicato: '.($post->published_at?->format('d/m/Y') ?? '—'),
        ];

        if (filled($post->notes)) {
            $righe[] = "Note: {$post->notes}";
        }

        $righe[] = "Testo:\n".($post->body ?: '(vuoto)');

        foreach ($post->channels as $c) {
            $righe[] = "Canale {$c->channel->label()}".($c->url ? " · {$c->url}" : '').(filled($c->body) ? "\nTesto adattato:\n{$c->body}" : '');
        }

        foreach ($post->sources as $s) {
            $righe[] = "Fonte ({$s->kind}): ".trim(($s->title ?? '').' '.($s->excerpt ?? ''));
        }

        if ($post->metrics->isNotEmpty()) {
            $righe[] = 'Impressioni: '.($post->latestImpressions() ?? '—').' · Interazioni: '.($post->latestInteractions() ?? '—');
        }

        return ToolResult::ok(implode("\n", $righe), $post->title);
    }
}
