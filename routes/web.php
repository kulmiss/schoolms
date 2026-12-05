<?php

declare(strict_types=1);

use App\Http\Controllers\AppShellController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\PublicPagesController;
use App\Http\Controllers\ServiceWorkerController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/auth/google/redirect', [GoogleController::class, 'redirect'])->name('google.redirect');
    Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('google.callback');
});

Route::get('/email/verify/{id}/{hash}', [VerifyEmailController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

Route::get('/sw.js', ServiceWorkerController::class)->name('service-worker');

// The public landing page for visitors; signed-in people and the installed app get the React app.
Route::get('/', LandingController::class)->name('landing');
Route::get('/privacy', [PublicPagesController::class, 'privacy'])->name('privacy');
Route::get('/terms', [PublicPagesController::class, 'terms'])->name('terms');
Route::get('/sitemap.xml', [PublicPagesController::class, 'sitemap'])->name('sitemap');
Route::get('/help', [HelpController::class, 'index'])->name('help');
Route::get('/help/{slug}', [HelpController::class, 'show'])->where('slug', '[a-z0-9]+(-[a-z0-9]+)*')->name('help.show');
Route::get('/robots.txt', [PublicPagesController::class, 'robots'])->name('robots');

// The React app handles every other page (also cached by the service worker as "/offline-shell").
Route::get('/{path?}', AppShellController::class)
    ->where('path', '^(?!api/|up$|auth/google/|sanctum/|email/verify/|sw\.js$|privacy$|terms$|sitemap\.xml$|robots\.txt$|help(/|$)).*')
    ->name('spa');
