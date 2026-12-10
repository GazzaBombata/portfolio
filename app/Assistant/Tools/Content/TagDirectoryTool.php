<?php

namespace App\Assistant\Tools\Content;

use App\Assistant\Tool;
use App\Assistant\ToolResult;
use App\Content\Mentions;
use App\Models\ContentPost;
use App\Models\ContentTag;

/**
 * La rubrica dei tag, e quali chiocciole di un post non ci sono. Il secondo
 * uso è quello che conta: prima di pubblicare si sa quali voci mancano.
 */
class TagDirectoryTool implements Tool
{
    public function name(): string
    {
        return 'rubrica_tag';
    }

    public function description(): string
    {
        return 'Elenca le voci della rubrica dei tag di LinkedIn. Con post_id dice anche quali chiocciole di quel post hanno una voce e quali mancano.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'post_id' => ['type' => ['integer', 'null'], 'description' => 'Il post di cui controllare i tag'],
            ],
        ];
    }

    public function run(array $input): ToolResult
    {
        $tags = ContentTag::query()->orderBy('handle')->get();
        $righe = $tags->map(fn (ContentTag $t): string => "- id {$t->id}: @{$t->handle} → {$t->linkedin_name} ({$t->urn})".($t->notes ? " · {$t->notes}" : ''));
        $testo = $tags->isEmpty() ? 'La rubrica dei tag è vuota.' : "Rubrica dei tag ({$tags->count()} voci):\n".$righe->implode("\n");

        if (filled($input['post_id'] ?? null)) {
            $post = ContentPost::query()->find($input['post_id']);

            if ($post === null) {
                return ToolResult::error("Nessun post con id {$input['post_id']}.");
            }

            $esito = Mentions::render((string) $post->body, $tags);
            $testo .= "\n\nNel post {$post->id}: ".($esito['resolved'] === [] ? 'nessun tag in rubrica' : 'in rubrica @'.implode(', @', $esito['resolved']))
                .'; '.($esito['missing'] === [] ? 'nessuno manca.' : 'mancano '.implode(', ', $esito['missing']).'.');
        }

        return ToolResult::ok($testo, 'Rubrica dei tag');
    }
}
