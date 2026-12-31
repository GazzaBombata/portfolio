<?php

namespace App\Providers;

use App\Assistant\Runner;
use App\Finance\Ai\Classifier;
use App\Finance\Ai\ClaudeClassifier;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Le rotte delle passkey le registra il plugin di Filament, dentro il
        // pannello. laravel/passkeys ne aprirebbe altre su /passkeys, fuori dal
        // pannello: un secondo modo di entrare che salta i suoi controlli.
        Passkeys::ignoreRoutes();

        $this->app->bind(Classifier::class, fn (): ClaudeClassifier => new ClaudeClassifier(
            apiKey: (string) config('ai.key'),
            model: (string) config('ai.model'),
        ));

        $this->app->bind(Runner::class, fn (): Runner => new Runner(
            apiKey: (string) config('ai.key'),
            // Quello della chat, non quello che classifica: vedi config/ai.php.
            model: (string) (config('ai.assistant_model') ?: config('ai.model')),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Pagine aperte a chi non ha fatto l'accesso: abbastanza per chiunque
        // passi di qui, poche per un crawler. Chi è entrato non si conta,
        // altrimenti il limite delle pagine pubbliche frenerebbe il lavoro.
        RateLimiter::for('public-pages', fn (Request $request) => $request->user()
            ? Limit::none()
            : Limit::perMinute(60)->by($request->ip()));
    }
}
