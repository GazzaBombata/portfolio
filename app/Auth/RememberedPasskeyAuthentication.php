<?php

namespace App\Auth;

use AdriaanZon\FilamentPasskeys\PasskeyAuthentication;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * La passkey come secondo fattore, con la stessa regola del codice: su un
 * dispositivo fidato non si ripete per sette giorni.
 *
 * Senza questa classe chi ha sia il codice sia una passkey, su un dispositivo
 * fidato, si vedrebbe chiedere la passkey a ogni accesso: il codice salterebbe
 * la sfida e la passkey no. Vedi App\Auth\RememberedAppAuthentication per il
 * perché della risposta diversa dentro e fuori dal login.
 */
class RememberedPasskeyAuthentication extends PasskeyAuthentication
{
    public function isEnabled(Authenticatable $user): bool
    {
        return parent::isEnabled($user) && ! TrustedDevices::skipsChallenge($user);
    }
}
