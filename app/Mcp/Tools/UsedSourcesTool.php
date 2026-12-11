<?php

namespace App\Mcp\Tools;

use App\Models\ContentSource;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-used-sources')]
#[Description('Le riunioni e i ticket di Personal Ticketing già diventati una card, con la card e il suo stato. Guardalo prima di creare una card, per non crearne due dalla stessa fonte.')]
#[IsReadOnly]
class UsedSourcesTool extends Tool
{
    public function handle(Request $request): Response
    {
        $sources = ContentSource::query()
            ->with('post:id,title,status')
            ->where('kind', 'personal_ticketing')
            ->whereNotNull('reference')
            ->whereNotNull('content_post_id')
            ->where('created_at', '>=', now()->subDays(max(1, min(365, (int) ($request->get('days') ?? 90)))))
            ->latest('id')
            ->limit(100)
            ->get();

        if ($sources->isEmpty()) {
            return Response::text('Nessuna fonte di Personal Ticketing è ancora diventata una card.');
        }

        return Response::text($sources->map(fn (ContentSource $s): string => "- {$s->reference}: card {$s->content_post_id}"
            .($s->post ? " «{$s->post->title}» ({$s->post->status->label()})" : ''))->implode("\n"));
    }

    public function schema(JsonSchema $schema): array
    {
        return ['days' => $schema->integer()->description('Quanti giorni indietro guardare, 90 se non indicato.')];
    }
}
