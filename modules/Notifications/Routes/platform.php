<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Notifications\Http\Controllers\PlatformCreditController;

Route::middleware('platform:schools.credits')->group(function (): void {
    Route::get('/schools/{school}/credits', [PlatformCreditController::class, 'show'])->name('schools.credits');
    Route::post('/schools/{school}/credits', [PlatformCreditController::class, 'add'])->name('schools.credits.add');
});
