<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Fraud\Http\Controllers\FraudController;

Route::prefix('fraud')->name('fraud.')->middleware('can:fraud.view')->group(function (): void {
    Route::get('/alerts', [FraudController::class, 'index'])->name('index');
    Route::post('/alerts/seen', [FraudController::class, 'seenAll'])->name('seen.all');
    Route::post('/alerts/{alert}/seen', [FraudController::class, 'seen'])->name('seen');
    Route::get('/settings', [FraudController::class, 'settings'])->name('settings');
    Route::put('/settings', [FraudController::class, 'saveSettings'])->name('settings.save');
});
