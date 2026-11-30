<?php

namespace App\Models;

use App\Content\Channel;
use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una lettura delle statistiche di un post su un canale, in un giorno.
 *
 * Le letture si accumulano invece di sovrascriversi: un post continua a
 * raccogliere impressioni per settimane, e la curva dice più dell'ultimo
 * numero.
 */
class ContentMetric extends Model
{
    use BelongsToUser;

    protected $fillable = ['content_post_id', 'channel', 'measured_on', 'impressions', 'engagements', 'reactions', 'comments', 'shares', 'source'];

    protected function casts(): array
    {
        return [
            'channel' => Channel::class,
            'measured_on' => 'date',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(ContentPost::class, 'content_post_id');
    }
}
