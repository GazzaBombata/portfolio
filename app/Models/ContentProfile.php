<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ContentProfile extends Model
{
    use BelongsToUser;

    /** I pilastri di partenza, dal profilo editoriale scritto con Scaling Tales. */
    public const DEFAULT_PILLARS = ['Processi e sistemi', 'Esperienza', 'Osservazioni di settore'];

    protected $fillable = [
        'body', 'pillars',
        'substack_feed_url', 'personal_ticketing_url', 'personal_ticketing_token',
        'public_archive', 'archive_featured', 'weekly_target',
    ];

    protected $hidden = ['personal_ticketing_token', 'mcp_token_hash'];

    /*
     * Gli stessi default della migrazione. Senza, un profilo appena creato da
     * current() li avrebbe solo in tabella e non in memoria: l'obiettivo
     * settimanale risulterebbe null fino alla richiesta dopo.
     */
    protected $attributes = [
        'public_archive' => false,
        'archive_featured' => 6,
        'weekly_target' => 2,
    ];

    protected function casts(): array
    {
        return [
            'pillars' => 'array',
            'personal_ticketing_token' => 'encrypted',
            'public_archive' => 'boolean',
            'archive_featured' => 'integer',
            'weekly_target' => 'integer',
            'mcp_token_created_at' => 'datetime',
        ];
    }

    /**
     * Chi possiede l'archivio pubblico. Le pagine pubbliche non hanno un
     * utente, quindi si guarda fuori dal filtro per utente; la spunta è
     * una sola in tutta la tabella (vedi la pagina del profilo).
     */
    public static function archiveOwner(): ?User
    {
        return static::acrossAllUsers()->where('public_archive', true)->first()?->user;
    }

    /**
     * A new token for the MCP server. The old one stops working; the new one
     * is returned once, to be shown once.
     */
    public function issueMcpToken(): string
    {
        $token = 'pf_'.Str::random(48);

        $this->forceFill(['mcp_token_hash' => self::hashMcpToken($token), 'mcp_token_created_at' => now()])->save();

        return $token;
    }

    public function revokeMcpToken(): void
    {
        $this->forceFill(['mcp_token_hash' => null, 'mcp_token_created_at' => null])->save();
    }

    public static function hashMcpToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function personalTicketingReady(): bool
    {
        return filled($this->personal_ticketing_url) && filled($this->personal_ticketing_token);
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
