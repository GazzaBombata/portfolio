<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use SensitiveParameter;

#[Fillable(['name', 'email', 'password', 'birth_date', 'height_cm', 'sex', 'activity_factor', 'health_notes', 'assistant_notes', 'finance_notes'])]
#[Hidden(['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    // Passkey (impronta, volto, PIN del dispositivo): secondo fattore al posto
    // del codice, o accesso diretto dalla pagina di login. Vedi
    // AdminPanelProvider e App\Auth\RememberedPasskeyAuthentication.
    use PasskeyAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'birth_date' => 'date',
            'activity_factor' => 'decimal:2',
            // Encrypted rather than plain: the TOTP seed mints valid codes for
            // as long as it exists, and the recovery codes skip the second
            // factor altogether.
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
        ];
    }

    /**
     * Who gets into the panel.
     *
     * Every account in this database was created deliberately — there is no
     * open sign-up, and the panel exposes no registration page — so being a
     * user IS the authorisation. Stated explicitly rather than left to
     * Filament's default, which grants access only in a local environment and
     * would lock everyone out of production without a word.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    /** Shown inside the authenticator app, to tell this account from the others. */
    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    /**
     * @return ?array<string>
     */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /**
     * @param  ?array<string>  $codes
     */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->save();
    }
}
