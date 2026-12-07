<?php

use App\Auth\RememberedAppAuthentication;
use App\Auth\RememberedPasskeyAuthentication;
use App\Auth\TrustedDevices;
use App\Filament\Pages\Profile;
use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function conPasskey(User $user): User
{
    $user->passkeys()->create([
        'name' => 'MacBook',
        'credential_id' => base64_encode(random_bytes(16)),
        'credential' => ['publicKey' => 'test'],
    ]);

    return $user;
}

it('offre l\'accesso con passkey sulla pagina di login', function () {
    $this->get(filament()->getLoginUrl())
        ->assertOk()
        ->assertSee('Accedi con passkey');
});

it('mostra la sezione delle passkey nel profilo', function () {
    $this->actingAs(User::factory()->create(['app_authentication_secret' => encrypt('ABCDEFGHIJKLMNOP')]));

    Livewire::test(Profile::class)
        ->assertOk()
        ->assertSee('Aggiungi una passkey');
});

it('conta una passkey come secondo fattore configurato', function () {
    $user = conPasskey(User::factory()->create());

    $attivi = collect(filament()->getPanel('admin')->getMultiFactorAuthenticationProviders())
        ->filter(fn ($provider) => $provider->isEnabled($user))
        ->keys()
        ->all();

    expect($attivi)->toContain('passkey');
});

it('serve le rotte delle passkey solo dal pannello', function () {
    expect(Route::has('filament.admin.passkey.login'))->toBeTrue()
        ->and(Route::getRoutes()->getByName('passkey.login'))->toBeNull();
});

/*
 * Con codice e passkey insieme, sul dispositivo fidato devono saltare tutti e
 * due: se ne saltasse uno solo, l'altro verrebbe chiesto a ogni accesso.
 */
it('sul dispositivo fidato non chiede né il codice né la passkey', function () {
    $user = conPasskey(User::factory()->create(['app_authentication_secret' => encrypt('ABCDEFGHIJKLMNOP')]));

    $token = Str::random(64);
    TrustedDevice::create([
        'user_id' => $user->id,
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDays(TrustedDevices::DAYS),
    ]);

    $chiede = fn (): array => TrustedDevices::whileDecidingTheChallenge(fn (): array => [
        RememberedAppAuthentication::make()->isEnabled($user),
        RememberedPasskeyAuthentication::make()->isEnabled($user),
    ]);

    expect($chiede())->toBe([true, true]);

    request()->cookies->set(TrustedDevices::COOKIE, $token);

    expect($chiede())->toBe([false, false])
        // Fuori dal login la domanda è «è configurato?», e la risposta resta sì.
        ->and(RememberedPasskeyAuthentication::make()->isEnabled($user))->toBeTrue();
});
