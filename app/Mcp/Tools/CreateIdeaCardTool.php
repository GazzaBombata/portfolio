<?php

namespace App\Mcp\Tools;

use App\Content\PostStatus;
use App\Filament\Resources\ContentPosts\ContentPostResource;
use App\Models\ContentPost;
use App\Models\ContentSource;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

/**
 * A card in the Idea column, made from a meeting or a ticket of Personal
 * Ticketing. The context is not anonymous: it stays in the panel, and the
 * source marked `personal_ticketing` is the reminder to reread the post with
 * that in mind before it goes out.
 *
 * One source, one card: a second card from the same meeting is refused while
 * the first is not discarded.
 */
#[Name('create-idea-card')]
#[Description('Crea una card nella colonna Idea della board, da una riunione o da un ticket di Personal Ticketing. La persona la svilupperà dopo. Non pubblica niente.')]
class CreateIdeaCardTool extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'angle' => ['required', 'string', 'max:2000'],
            'context' => ['nullable', 'string', 'max:20000'],
            'pillar' => ['nullable', 'string', 'max:100'],
            'source_ref' => ['required', 'string', 'regex:/^(session|ticket):\d+$/'],
            'source_title' => ['nullable', 'string', 'max:250'],
        ], [
            'source_ref.regex' => 'source_ref deve essere session:<id> o ticket:<id>.',
        ]);

        $existing = ContentSource::query()
            ->with('post:id,title,status')
            ->where('kind', 'personal_ticketing')
            ->where('reference', $data['source_ref'])
            ->whereHas('post', fn ($q) => $q->where('status', '!=', PostStatus::Discarded->value))
            ->first();

        if ($existing !== null) {
            return Response::error("Da {$data['source_ref']} esiste già la card {$existing->content_post_id} «{$existing->post?->title}».");
        }

        $post = DB::transaction(function () use ($data): ContentPost {
            $post = ContentPost::create([
                'title' => $data['title'],
                'status' => PostStatus::Idea,
                'pillar' => $data['pillar'] ?? null,
                'notes' => $data['angle'],
            ]);

            ContentSource::create([
                'content_post_id' => $post->id,
                'kind' => 'personal_ticketing',
                'reference' => $data['source_ref'],
                'title' => $data['source_title'] ?? $data['title'],
                'excerpt' => $data['context'] ?? null,
            ]);

            return $post;
        });

        return Response::text("Card {$post->id} creata nella colonna Idea: ".ContentPostResource::getUrl('edit', ['record' => $post]));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('Titolo di lavoro, breve.')->required(),
            'angle' => $schema->string()->description('L\'angolo del post: la tesi o l\'episodio, in due o tre frasi.')->required(),
            'context' => $schema->string()->description('Il contesto dalla fonte: cosa è successo, chi ha detto cosa, i dettagli utili per scrivere. Resta nel pannello.'),
            'pillar' => $schema->string()->description('Uno dei pilastri del profilo editoriale.'),
            'source_ref' => $schema->string()->description('La fonte in Personal Ticketing: session:<id> per una riunione, ticket:<id> per un ticket.')->required(),
            'source_title' => $schema->string()->description('Il titolo della riunione o l\'oggetto del ticket.'),
        ];
    }
}
