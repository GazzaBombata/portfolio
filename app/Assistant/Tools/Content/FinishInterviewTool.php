<?php

namespace App\Assistant\Tools\Content;

use App\Assistant\ChangesSomething;
use App\Assistant\Tool;
use App\Assistant\ToolResult;
use App\Models\ContentInterview;

class FinishInterviewTool implements ChangesSomething, Tool
{
    public function name(): string
    {
        return 'chiudi_intervista';
    }

    public function description(): string
    {
        return 'Chiude l\'intervista aperta con un riassunto di due o tre frasi e gli impegni presi (foto da mandare, eventi da confermare). Gli impegni tornano all\'intervista successiva.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'riassunto' => ['type' => 'string'],
                'impegni' => ['type' => 'array', 'items' => ['type' => 'string']],
            ],
            'required' => ['riassunto'],
        ];
    }

    public function run(array $input): ToolResult
    {
        $intervista = ContentInterview::query()->whereNull('finished_at')->latest('started_at')->first();

        if ($intervista === null) {
            return ToolResult::error('Non c\'è nessuna intervista aperta.');
        }

        $intervista->update([
            'finished_at' => now(),
            'summary' => $input['riassunto'],
            'commitments' => array_values(array_filter($input['impegni'] ?? [], 'filled')),
        ]);

        $idee = $intervista->posts()->count();

        return ToolResult::ok("Intervista chiusa: {$idee} idee salvate, ".count($intervista->commitments ?? []).' impegni.', 'Intervista chiusa');
    }
}
