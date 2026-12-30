<?php

namespace App\Models;

use App\Content\Channel;
use App\Content\PostStatus;
use App\Content\PublicBody;
use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ContentPost extends Model
{
    use BelongsToUser;

    protected $fillable = [
        'title', 'slug', 'status', 'kind', 'pillar', 'body', 'notes', 'planned_for', 'published_at',
        'is_reference', 'is_public', 'attachments', 'content_interview_id', 'notion_key',
    ];

    /** Le estensioni che l'archivio pubblico mostra come immagini. */
    public const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    /**
     * Gli allegati che sono immagini, nell'ordine in cui stanno sul post.
     * Video, PDF e presentazioni restano nel pannello: l'archivio pubblico
     * mostra quello che su LinkedIn si vedeva sotto il testo.
     *
     * @return array<int, string>
     */
    public function images(): array
    {
        return array_values(array_filter(
            (array) $this->attachments,
            fn ($path): bool => is_string($path) && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::IMAGE_EXTENSIONS, true),
        ));
    }

    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'planned_for' => 'datetime',
            'published_at' => 'datetime',
            'is_reference' => 'boolean',
            'is_public' => 'boolean',
            'attachments' => 'array',
        ];
    }

    protected static function booted(): void
    {
        /*
         * Lo slug nasce una volta e non segue il titolo. È l'indirizzo pubblico
         * del post nell'archivio: se cambiasse con il titolo, un link già
         * condiviso smetterebbe di funzionare.
         */
        static::creating(function (self $post): void {
            if (blank($post->slug)) {
                $post->slug = static::uniqueSlug($post->title, $post->user_id);
            }
        });
    }

    public static function uniqueSlug(string $title, ?int $userId): string
    {
        $base = Str::slug(Str::limit($title, 80, '')) ?: 'post';
        $slug = $base;
        $n = 2;

        while (static::acrossAllUsers()->where('user_id', $userId)->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$n}";
            $n++;
        }

        return $slug;
    }

    public function channels(): HasMany
    {
        return $this->hasMany(ContentPostChannel::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(ContentMetric::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(ContentSource::class);
    }

    public function interview(): BelongsTo
    {
        return $this->belongsTo(ContentInterview::class, 'content_interview_id');
    }

    public function channel(Channel $channel): ?ContentPostChannel
    {
        return $this->channels->firstWhere('channel', $channel);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', PostStatus::Published);
    }

    /**
     * Le impressioni del post: per ogni canale l'ultima rilevazione, sommate.
     *
     * Le rilevazioni sono cumulative: sommarle tutte conterebbe la stessa
     * impressione una volta per ogni giorno in cui è stata letta.
     */
    public function latestImpressions(): ?int
    {
        $ultime = $this->metrics
            ->sortByDesc('measured_on')
            ->unique('channel')
            ->whereNotNull('impressions');

        return $ultime->isEmpty() ? null : (int) $ultime->sum('impressions');
    }

    public function latestInteractions(): ?int
    {
        $ultime = $this->metrics->sortByDesc('measured_on')->unique('channel');

        // Il totale dato dalla fonte vince sulla somma delle parti: LinkedIn conta
        // fra le interazioni anche i clic, che le parti non hanno.
        $valori = $ultime->map(fn (ContentMetric $m): ?int => match (true) {
            $m->engagements !== null => $m->engagements,
            $m->reactions === null && $m->comments === null && $m->shares === null => null,
            default => (int) $m->reactions + (int) $m->comments + (int) $m->shares,
        })->filter(fn ($v) => $v !== null);

        return $valori->isEmpty() ? null : (int) $valori->sum();
    }

    /** Il testo per l'archivio pubblico, senza spunti e note di lavoro. */
    public function publicBody(): string
    {
        return PublicBody::from($this->body);
    }

    /** Il testo da usare su un canale: quello adattato se c'è, altrimenti quello del post. */
    public function bodyFor(Channel $channel): string
    {
        $adattato = $this->channel($channel)?->body;

        return (string) (filled($adattato) ? $adattato : $this->body);
    }
}
