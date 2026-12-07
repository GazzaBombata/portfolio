<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContentInterview extends Model
{
    use BelongsToUser;

    protected $fillable = ['since', 'started_at', 'finished_at', 'digest_status', 'digest_error', 'digest_id', 'summary', 'commitments'];

    protected function casts(): array
    {
        return [
            'since' => 'date',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'commitments' => 'array',
        ];
    }

    public function sources(): HasMany
    {
        return $this->hasMany(ContentSource::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(ContentPost::class);
    }
}
