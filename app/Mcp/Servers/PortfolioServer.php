<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\CreateIdeaCardTool;
use App\Mcp\Tools\ReadPostTool;
use App\Mcp\Tools\ReadProfileTool;
use App\Mcp\Tools\ReferencePostsTool;
use App\Mcp\Tools\SearchPostsTool;
use App\Mcp\Tools\UsedSourcesTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * The content board of one person, for the assistant of Personal Ticketing
 * (and any MCP client the person connects with their token). It reads the
 * profile and the posts, and makes cards in the Idea column. It does not
 * write post texts and does not publish.
 */
#[Name('Portfolio contenuti')]
#[Version('1.0.0')]
#[Instructions('La board dei contenuti di una persona: post LinkedIn e newsletter. Prima di proporre una card leggi il profilo editoriale e qualche post pubblicato o di riferimento, e controlla con list-used-sources che dalla stessa fonte non ci sia già una card. Le card nascono nella colonna Idea: la persona le sviluppa dopo.')]
class PortfolioServer extends Server
{
    protected array $tools = [
        ReadProfileTool::class,
        SearchPostsTool::class,
        ReadPostTool::class,
        ReferencePostsTool::class,
        UsedSourcesTool::class,
        CreateIdeaCardTool::class,
    ];
}
