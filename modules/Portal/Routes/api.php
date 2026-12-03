<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Portal\Http\Controllers\PortalController;
use Modules\Portal\Http\Controllers\RequestController;

// Parents: only their own children (checked inside).
Route::prefix('portal')->name('portal.')->middleware('can:portal.view')->group(function (): void {
    Route::get('/', [PortalController::class, 'index'])->name('index');
    Route::get('/children/{student}', [PortalController::class, 'child'])->name('child');
});

// Students: their own page.
Route::get('portal/me', [PortalController::class, 'me'])->middleware('can:portal.self')->name('portal.me');

// Parent requests: parents ask (own children), the office answers (D134, D136).
Route::prefix('portal/requests')->name('portal.requests.')->group(function (): void {
    Route::middleware('can:portal.view')->group(function (): void {
        Route::get('/options', [RequestController::class, 'options'])->name('options');
        Route::get('/mine', [RequestController::class, 'mine'])->name('mine');
        Route::post('/', [RequestController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('/{parentRequest}/letter', [RequestController::class, 'letter'])->middleware('throttle:30,1')->name('letter');
    });

    Route::middleware('can:portal.requests')->group(function (): void {
        Route::get('/', [RequestController::class, 'inbox'])->name('inbox');
        Route::post('/{parentRequest}/decide', [RequestController::class, 'decide'])->name('decide');
    });
});
