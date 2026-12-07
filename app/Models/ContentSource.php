<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Da dove nasce un contenuto: un link, un file, un passaggio dell'intervista,
 * uno spunto arrivato da Personal Ticketing.
 *
 * Tenerne traccia serve due volte. Quando si scrive la bozza, perché la fonte
 * dice cosa è stato detto davvero. E dopo, perché uno spunto di Personal
 * Ticketing è già anonimo e deve restarlo: sapere che un post viene da lì è
 * il promemoria di rileggerlo con quell'occhio.
 */
class ContentSource extends Model
{
    use BelongsToUser;

    public const KINDS = [
        'link' => 'Link',
        'file' => 'File',
        'interview' => 'Intervista',
        'personal_ticketing' => 'Personal Ticketing',
        'note' => 'Nota',
    ];

    protected $fillable = ['content_post_id', 'content_interview_id', 'kind', 'title', 'reference', 'excerpt', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(ContentPost::class, 'content_post_id');
    }

    public function interview(): BelongsTo
    {
        return $this->belongsTo(ContentInterview::class, 'content_interview_id');
    }
}
