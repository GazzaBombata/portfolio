<?php

namespace App\Assistant\Tools\Content;

use App\Assistant\ChangesSomething;
use App\Assistant\Tool;
use App\Assistant\ToolResult;
use App\Content\Channel;
use App\Content\PostStatus;
use App\Models\ContentInterview;
use App\Models\ContentPost;
use App\Models\ContentSource;

class CreateIdeaTool implements ChangesSomething, Tool
{
    public function name(): string
    {
        return 'crea_idea';
    }

    public function description(): string
    {
        return 'Salva uno spunto approvato come Idea nella board. Usalo solo dopo che la persona ha detto di sì a quello spunto.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'titolo' => ['type' => 'string', 'description' => 'Titolo di lavoro, breve'],
                'angolo' => ['type' => 'string', 'description' => 'L\'angolo del post: la tesi o l\'episodio, in due o tre frasi'],
                'pilastro' => ['type' => ['string', 'null'], 'description' => 'Uno dei pilastri editoriali'],
                'canale' => ['type' => ['string', 'null'], 'enum' => [...array_map(fn (Channel $c): string => $c->value, Channel::cases()), null]],
                'estratto' => ['type' => ['string', 'null'], 'description' => 'Le parole della persona da cui nasce lo spunto, riportate fedelmente'],
                'fonte_id' => ['type' => ['integer', 'null'], 'description' => 'L\'id della fonte di Personal Ticketing, se lo spunto nasce da lì'],
            ],
            'required' => ['titolo', 'angolo'],
        ];
    }

    public function run(array $input): ToolResult
    {
        $intervista = ContentInterview::query()->whereNull('finished_at')->latest('started_at')->first();

        $post = ContentPost::create([
            'title' => $input['titolo'],
            'status' => PostStatus::Idea,
            'pillar' => $input['pilastro'] ?? null,
            'notes' => $input['angolo'],
            'content_interview_id' => $intervista?->id,
        ]);

        if (filled($input['canale'] ?? null) && ($canale = Channel::tryFrom($input['canale'])) !== null) {
            $post->channels()->create(['user_id' => $post->user_id, 'channel' => $canale]);
        }

        if (filled($input['estratto'] ?? null)) {
            ContentSource::create([
                'content_post_id' => $post->id,
                'content_interview_id' => $intervista?->id,
                'kind' => 'interview',
                'title' => 'Dall\'intervista del '.now()->format('d/m/Y'),
                'excerpt' => $input['estratto'],
            ]);
        }

        if (filled($input['fonte_id'] ?? null)) {
            ContentSource::query()->whereKey($input['fonte_id'])->update(['content_post_id' => $post->id]);
        }

        return ToolResult::ok("Idea salvata con id {$post->id}: {$post->title}.", "Idea: {$post->title}");
    }
}
