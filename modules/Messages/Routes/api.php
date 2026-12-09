<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Messages\Http\Controllers\MessageController;

// Who may read or write is checked inside: parents, the office, teachers, leadership (D120, D130).
Route::prefix('messages')->name('messages.')->group(function (): void {
    Route::get('/', [MessageController::class, 'index'])->name('index');
    Route::get('/info', [MessageController::class, 'info'])->name('info');
    Route::get('/contacts', [MessageController::class, 'contacts'])->middleware('throttle:60,1')->name('contacts');
    Route::post('/', [MessageController::class, 'store'])->middleware('throttle:30,1')->name('store');

    Route::middleware('can:messages.manage')->group(function (): void {
        Route::get('/settings', [MessageController::class, 'settings'])->name('settings');
        Route::put('/settings', [MessageController::class, 'saveSettings'])->name('settings.save');
    });

    Route::get('/{conversation}', [MessageController::class, 'show'])->name('show');
    Route::post('/{conversation}/reply', [MessageController::class, 'reply'])->middleware('throttle:60,1')->name('reply');
});
