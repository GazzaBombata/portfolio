<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class ContentProfileVersion extends Model
{
    use BelongsToUser;

    protected $fillable = ['user_id', 'body', 'pillars'];

    protected function casts(): array
    {
        return ['pillars' => 'array'];
    }
}
