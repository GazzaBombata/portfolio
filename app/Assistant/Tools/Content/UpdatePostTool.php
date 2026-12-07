<?php

namespace App\Assistant\Tools\Content;

use App\Assistant\ChangesSomething;
use App\Assistant\Tool;
use App\Assistant\ToolResult;
use App\Content\PostStatus;
use App\Models\ContentPost;
use Carbon\CarbonImmutable;

class UpdatePostTool implements ChangesSomething, Tool
{
    public function name(): string
    {
        return 'modifica_post';
    }

    public function description(): string
    {
        return 'Cambia stato, data prevista, titolo, pilastro o note di un post. Passa solo i campi da cambiare. Non può segnare un post come Pubblicato: lo fa la pubblicazione, o la persona dal pannello con il link.';
    }

    public function schema(): array
    {
        $stati = array_values(array_diff(array_map(fn (PostStatus $s): string => $s->value, PostStatus::cases()), [PostStatus::Published->value]));

        return [
            'type' => 'object',
            'properties' => [
                'post_id' => ['type' => 'integer'],
                'stato' => ['type' => ['string', 'null'], 'enum' => [...$stati, null]],
                'data_prevista' => ['type' => ['string', 'null'], 'description' => 'AAAA-MM-GG HH:MM'],
                'titolo' => ['type' => ['string', 'null']],
                'pilastro' => ['type' => ['string', 'null']],
                'note' => ['type' => ['string', 'null']],
            ],
            'required' => ['post_id'],
        ];
    }

    public function run(array $input): ToolResult
    {
        $post = ContentPost::query()->find($input['post_id']);

        if ($post === null) {
            return ToolResult::error("Nessun post con id {$input['post_id']}.");
        }

        if (($input['stato'] ?? null) === PostStatus::Published->value) {
            return ToolResult::error('Un post diventa Pubblicato solo con il suo link: dalla pubblicazione su LinkedIn o dal pannello.');
        }

        $stato = filled($input['stato'] ?? null) ? PostStatus::tryFrom($input['stato']) : null;
        $data = filled($input['data_prevista'] ?? null) ? CarbonImmutable::parse($input['data_prevista']) : null;

        // Programmato senza data non vuol dire niente: il calendario non saprebbe dove metterlo.
        if ($stato === PostStatus::Scheduled && $data === null && $post->planned_for === null) {
            return ToolResult::error('Per programmare un post serve una data prevista. Chiedila.');
        }

        $post->fill(array_filter([
            'status' => $stato,
            'planned_for' => $data,
            'title' => $input['titolo'] ?? null,
            'pillar' => $input['pilastro'] ?? null,
            'notes' => $input['note'] ?? null,
        ], fn ($v): bool => $v !== null))->save();

        return ToolResult::ok(
            "Post {$post->id} aggiornato: {$post->status->label()}".($post->planned_for ? ', previsto per '.$post->planned_for->format('d/m/Y H:i') : '').'.',
            "{$post->title}: {$post->status->label()}",
        );
    }
}
