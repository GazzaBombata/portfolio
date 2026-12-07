<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

/** Il collegamento a un account esterno (oggi solo LinkedIn) con cui pubblicare. */
class ContentAccount extends Model
{
    use BelongsToUser;

    protected $fillable = ['provider', 'external_id', 'name', 'access_token', 'expires_at'];

    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'expires_at' => 'datetime',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
