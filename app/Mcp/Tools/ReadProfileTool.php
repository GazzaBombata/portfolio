<?php

namespace App\Mcp\Tools;

use App\Models\ContentProfile;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('read-profile')]
#[Description('Il profilo editoriale: chi scrive, per chi, con che tono, e i pilastri editoriali. Leggilo prima di proporre un contenuto.')]
#[IsReadOnly]
class ReadProfileTool extends Tool
{
    public function handle(Request $request): Response
    {
        $profile = ContentProfile::current();

        return Response::text('Pilastri: '.implode(', ', $profile->pillarList())."\n\n".($profile->body ?: '(profilo editoriale non ancora scritto)'));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
