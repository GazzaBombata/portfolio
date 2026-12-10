<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Model;

/**
 * Una voce della rubrica dei tag: come si scrive nel testo (handle), come si
 * chiama su LinkedIn e il suo identificativo. Vedi App\Content\Mentions.
 */
class ContentTag extends Model
{
    use BelongsToUser;

    protected $fillable = ['handle', 'linkedin_name', 'urn', 'profile_url', 'notes'];

    /**
     * Riconduce quello che si trova copiando da LinkedIn al formato che l'API
     * dei post accetta. Nel sorgente di una pagina l'identificativo compare
     * come fsd_profile o fsd_company; nell'indirizzo dell'area di
     * amministrazione di un'azienda come numero. Null se non è niente di noto.
     */
    public static function normalizeUrn(string $valore): ?string
    {
        $valore = trim($valore);

        return match (true) {
            (bool) preg_match('/^\d+$/', $valore) => 'urn:li:organization:'.$valore,
            (bool) preg_match('/^urn:li:(?:organization|company|fsd_company):(\d+)$/', $valore, $m) => 'urn:li:organization:'.$m[1],
            (bool) preg_match('/^urn:li:(?:person|fsd_profile):([A-Za-z0-9_-]+)$/', $valore, $m) => 'urn:li:person:'.$m[1],
            default => null,
        };
    }

    public function isOrganization(): bool
    {
        return str_starts_with($this->urn, 'urn:li:organization:');
    }
}
