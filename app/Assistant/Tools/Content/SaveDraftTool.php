<?php

namespace App\Assistant\Tools\Content;

use App\Assistant\ChangesSomething;
use App\Assistant\Tool;
use App\Assistant\ToolResult;
use App\Content\Channel;
use App\Content\PostCheck;
use App\Content\PostStatus;
use App\Models\ContentPost;

/**
 * Scrive il testo di una bozza.
 *
 * La bozza la scrive il modello della chat, con il profilo editoriale e i post
 * di riferimento davanti: questo strumento la salva soltanto. Uno stato più
 * avanti di «Bozza» non torna indietro: riscrivere il testo di un post in
 * revisione non lo rimanda fra le bozze.
 */
class SaveDraftTool implements ChangesSomething, Tool
{
    public function name(): string
    {
        return 'salva_bozza';
    }

    public function description(): string
    {
        return 'Salva il testo di una bozza su un post esistente. Con «canale» salva la versione adattata a quel canale invece del testo principale. Un\'Idea diventa Bozza.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'post_id' => ['type' => 'integer'],
                'testo' => ['type' => 'string', 'description' => 'Il testo completo, pronto da pubblicare'],
                'titolo' => ['type' => ['string', 'null']],
                'canale' => ['type' => ['string', 'null'], 'enum' => [...array_map(fn (Channel $c): string => $c->value, Channel::cases()), null]],
            ],
            'required' => ['post_id', 'testo'],
        ];
    }

    public function run(array $input): ToolResult
    {
        $post = ContentPost::query()->find($input['post_id']);

        if ($post === null) {
            return ToolResult::error("Nessun post con id {$input['post_id']}. Cercalo prima con cerca_post.");
        }

        $canale = filled($input['canale'] ?? null) ? Channel::tryFrom($input['canale']) : null;

        if ($canale !== null) {
            $post->channels()->updateOrCreate(['channel' => $canale], ['user_id' => $post->user_id, 'body' => $input['testo']]);
        } else {
            $post->body = $input['testo'];
        }

        if (filled($input['titolo'] ?? null)) {
            $post->title = $input['titolo'];
        }

        if ($post->status === PostStatus::Idea) {
            $post->status = PostStatus::Draft;
        }

        $post->save();

        $parole = PostCheck::words($input['testo']);
        $errori = collect(PostCheck::run($input['testo'], $post))->where('level', 'error')->count();

        return ToolResult::ok(
            "Bozza salvata sul post {$post->id} ({$parole} parole".($canale ? ", versione per {$canale->label()}" : '').'). Stato: '.$post->status->label().".\n"
                .PostCheck::summary($input['testo'], $post),
            "Bozza: {$post->title}".($errori > 0 ? " · {$errori} da correggere" : ''),
        );
    }
}
