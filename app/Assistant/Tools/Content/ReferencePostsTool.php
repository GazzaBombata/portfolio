<?php

namespace App\Assistant\Tools\Content;

use App\Assistant\Tool;
use App\Assistant\ToolResult;
use App\Models\ContentPost;

/**
 * I post che fanno da esempio di tono.
 *
 * Stanno in uno strumento e non nel prompt: sono qualche migliaio di parole, e
 * servono solo quando si scrive una bozza. Nel blocco variabile si pagherebbero
 * a ogni domanda, anche a «quanti post ho programmato?».
 */
class ReferencePostsTool implements Tool
{
    public function name(): string
    {
        return 'post_di_riferimento';
    }

    public function description(): string
    {
        return 'Restituisce per intero i post di riferimento, quelli che hanno funzionato meglio. Leggili prima di scrivere una bozza.';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => (object) []];
    }

    public function run(array $input): ToolResult
    {
        $posts = ContentPost::query()->with('metrics')->where('is_reference', true)->whereNotNull('body')->get();

        if ($posts->isEmpty()) {
            return ToolResult::ok('Nessun post è segnato come riferimento. Scrivi seguendo il profilo editoriale.', 'Nessun riferimento');
        }

        $testo = $posts->map(fn (ContentPost $p): string => "### {$p->title}"
            .($p->latestImpressions() ? ' ('.number_format($p->latestImpressions(), 0, ',', '.').' impressioni)' : '')
            ."\n{$p->body}")->implode("\n\n");

        return ToolResult::ok($testo, $posts->count().' post di riferimento');
    }
}
