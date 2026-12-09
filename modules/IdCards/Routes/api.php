<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\IdCards\Http\Controllers\IdCardController;

// Already behind sign-in, the chosen school, staff security and this module's ON/OFF switch.
Route::prefix('idcards')->name('idcards.')->middleware('can:idcards.print')->group(function (): void {
    Route::get('/setup', [IdCardController::class, 'setup'])->name('setup');
    Route::put('/settings', [IdCardController::class, 'settings'])->name('settings');
    Route::get('/students', [IdCardController::class, 'students'])->name('students');
    Route::get('/staff', [IdCardController::class, 'staff'])->name('staff');
    Route::get('/pdf', [IdCardController::class, 'pdf'])->middleware('throttle:20,1')->name('pdf');
});
