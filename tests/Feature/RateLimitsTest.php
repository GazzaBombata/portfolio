<?php

use App\Filament\Auth\RequestPasswordReset;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => Filament::setCurrentPanel('admin'));

it('risponde 429 in italiano dopo 60 visite al minuto', function () {
    foreach (range(1, 60) as $visita) {
        $this->get('/')->assertOk();
    }

    $this->get('/')->assertStatus(429)->assertSee('Troppe richieste');
});

it('conta le visite per IP', function () {
    foreach (range(1, 60) as $visita) {
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])->get('/')->assertOk();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->get('/')->assertOk();
});

it('limita anche le pagine del pannello a chi non ha fatto l\'accesso', function () {
    foreach (range(1, 60) as $visita) {
        $this->get('/admin/login')->assertOk();
    }

    $this->get('/admin/password-reset/request')->assertStatus(429);
});

it('conta anche l\'archivio dei contenuti, insieme alla home', function () {
    foreach (range(1, 60) as $visita) {
        $this->get('/')->assertOk();
    }

    $this->get('/contenuti')->assertStatus(429);
    $this->get('/contenuti/un-post')->assertStatus(429);
});

it('lascia le immagini dei post fuori dal limite', function () {
    foreach (range(1, 70) as $visita) {
        $this->get('/contenuti/inesistente/immagini/0')->assertNotFound();
    }
});

it('non frena chi ha fatto l\'accesso', function () {
    $this->actingAs(User::factory()->create());

    foreach (range(1, 70) as $visita) {
        $this->get('/')->assertOk();
    }
});

it('ferma le richieste di reset dallo stesso IP entro l\'ora, anche lente', function () {
    Notification::fake();
    $utente = User::factory()->create();

    foreach (range(1, 5) as $richiesta) {
        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => Str::random(8).'@example.com'])
            ->call('request');

        // Oltre la finestra di Filament, così resta solo il tetto sull'ora.
        $this->travel(2)->minutes();
    }

    Livewire::test(RequestPasswordReset::class)
        ->fillForm(['email' => $utente->email])
        ->call('request');

    FilamentNotification::assertNotified('Troppe richieste');
    Notification::assertNothingSent();
});
