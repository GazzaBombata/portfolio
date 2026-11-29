<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

class ContentProfile extends Model
{
    use BelongsToUser;

    /** I pilastri di partenza, dal profilo editoriale scritto con Scaling Tales. */
    public const DEFAULT_PILLARS = ['Processi e sistemi', 'Esperienza', 'Osservazioni di settore'];

    protected $fillable = ['body', 'pillars'];

    protected function casts(): array
    {
        return ['pillars' => 'array'];
    }

    protected static function booted(): void
    {
        // La versione che viene sostituita si conserva: vedi la migrazione.
        static::updating(function (self $profile): void {
            if ($profile->isDirty(['body', 'pillars'])) {
                ContentProfileVersion::create([
                    'user_id' => $profile->user_id,
                    'body' => $profile->getOriginal('body'),
                    'pillars' => $profile->getOriginal('pillars'),
                ]);
            }
        });
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate([], ['pillars' => self::DEFAULT_PILLARS]);
    }

    /** @return array<int, string> */
    public function pillarList(): array
    {
        return array_values(array_filter($this->pillars ?: self::DEFAULT_PILLARS));
    }
}
