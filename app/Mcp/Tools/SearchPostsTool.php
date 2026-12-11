<?php

namespace App\Mcp\Tools;

use App\Assistant\Tools\Content\SearchPostsTool as PanelSearchPosts;
use App\Content\PostStatus;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search-posts')]
#[Description('Cerca i post e le card per stato (idea, draft, review, scheduled, published, discarded), testo o periodo. Restituisce id, stato, date e titolo: per il testo usa read-post.')]
#[IsReadOnly]
class SearchPostsTool extends Tool
{
    use Delegates;

    public function handle(Request $request): Response
    {
        return $this->delegate(new PanelSearchPosts, [
            'stato' => $request->get('status'),
            'testo' => $request->get('text'),
            'dal' => $request->get('from'),
            'al' => $request->get('to'),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(array_map(fn (PostStatus $s): string => $s->value, PostStatus::cases()))->description('Lo stato.'),
            'text' => $schema->string()->description('Parole da cercare nel titolo o nel testo.'),
            'from' => $schema->string()->description('Dal giorno, AAAA-MM-GG.'),
            'to' => $schema->string()->description('Al giorno, AAAA-MM-GG.'),
        ];
    }
}
