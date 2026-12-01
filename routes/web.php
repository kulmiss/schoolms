<?php

declare(strict_types=1);

use App\Http\Controllers\AppShellController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\VerifyEmailController;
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

// The React app handles every other page (also cached by the service worker as "/offline-shell").
Route::get('/{path?}', AppShellController::class)
    ->where('path', '^(?!api/|up$|auth/google/|sanctum/|email/verify/|sw\.js$).*')
    ->name('spa');
