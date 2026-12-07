<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

/** Un articolo firmato su una testata esterna. Vedi la migrazione. */
class PressArticle extends Model
{
    use BelongsToUser;

    protected $fillable = ['title', 'outlet', 'url', 'published_at', 'coauthors'];

    protected function casts(): array
    {
        return ['published_at' => 'date'];
    }
}
