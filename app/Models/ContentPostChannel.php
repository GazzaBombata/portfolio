<?php

namespace App\Models;

use App\Content\Channel;
use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentPostChannel extends Model
{
    use BelongsToUser;

    protected $fillable = ['content_post_id', 'channel', 'body', 'url', 'external_id', 'published_at', 'auto_publish', 'last_error'];

    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
            'published_at' => 'datetime',
            'auto_publish' => 'boolean',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(ContentPost::class, 'content_post_id');
    }
}
