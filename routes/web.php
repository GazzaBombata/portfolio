<?php

use App\Http\Controllers\Content\ArchiveController;
use App\Http\Controllers\Content\LinkedInController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->middleware('throttle:public-pages')->name('home');

// L'archivio pubblico dei post. Le immagini restano fuori dal limite: una pagina
// sola ne carica diverse, e chi legge due post di fila lo esaurirebbe.
Route::get('/contenuti', [ArchiveController::class, 'index'])->middleware('throttle:public-pages')->name('content.archive');
Route::get('/contenuti/{slug}', [ArchiveController::class, 'show'])->middleware('throttle:public-pages')->name('content.archive.show');
Route::get('/contenuti/{slug}/immagini/{index}', [ArchiveController::class, 'image'])->whereNumber('index')->name('content.archive.image');

// Il collegamento a LinkedIn: fuori dal pannello perché LinkedIn richiama un indirizzo fisso.
Route::middleware('auth')->prefix('admin/contenuti/linkedin')->group(function () {
    Route::get('/collega', [LinkedInController::class, 'connect'])->name('content.linkedin.connect');
    Route::get('/callback', [LinkedInController::class, 'callback'])->name('content.linkedin.callback');
});
