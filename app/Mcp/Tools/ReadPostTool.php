<?php

namespace App\Mcp\Tools;

use App\Assistant\Tools\Content\ReadPostTool as PanelReadPost;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('read-post')]
#[Description('Legge un post per intero: testo, note, versioni per canale, fonti e statistiche.')]
#[IsReadOnly]
class ReadPostTool extends Tool
{
    use Delegates;

    public function handle(Request $request): Response
    {
        return $this->delegate(new PanelReadPost, ['post_id' => (int) $request->get('post_id')]);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['post_id' => $schema->integer()->description('L\'id del post.')->required()];
    }
}
