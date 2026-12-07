<?php

use App\Http\Controllers\Content\ArchiveController;
use App\Http\Controllers\Content\LinkedInController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// L'archivio pubblico dei post.
Route::get('/contenuti', [ArchiveController::class, 'index'])->name('content.archive');
Route::get('/contenuti/{slug}', [ArchiveController::class, 'show'])->name('content.archive.show');
Route::get('/contenuti/{slug}/immagini/{index}', [ArchiveController::class, 'image'])->whereNumber('index')->name('content.archive.image');

// Il collegamento a LinkedIn: fuori dal pannello perché LinkedIn richiama un indirizzo fisso.
Route::middleware('auth')->prefix('admin/contenuti/linkedin')->group(function () {
    Route::get('/collega', [LinkedInController::class, 'connect'])->name('content.linkedin.connect');
    Route::get('/callback', [LinkedInController::class, 'callback'])->name('content.linkedin.callback');
});
