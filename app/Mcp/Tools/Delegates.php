<?php

namespace App\Mcp\Tools;

use App\Assistant\Tool as AssistantTool;
use Laravel\Mcp\Response;

/**
 * The MCP tools that only read are the panel assistant's own tools, exposed
 * again: one place where a post list or a post is put into words.
 */
trait Delegates
{
    /** @param array<string, mixed> $input */
    protected function delegate(AssistantTool $tool, array $input): Response
    {
        $result = $tool->run($input);

        return $result->isError ? Response::error($result->content) : Response::text($result->content);
    }
}
