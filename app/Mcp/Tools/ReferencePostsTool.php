<?php

namespace App\Mcp\Tools;

use App\Assistant\Tools\Content\ReferencePostsTool as PanelReferencePosts;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('reference-posts')]
#[Description('I post di riferimento per intero, quelli che hanno funzionato meglio: servono a capire il tono e il taglio.')]
#[IsReadOnly]
class ReferencePostsTool extends Tool
{
    use Delegates;

    public function handle(Request $request): Response
    {
        return $this->delegate(new PanelReferencePosts, []);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
