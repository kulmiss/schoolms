<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Finance\Http\Controllers\FinanceController;

Route::prefix('finance')->name('finance.')->group(function (): void {
    Route::middleware('can:finance.view')->group(function (): void {
        Route::get('/entries', [FinanceController::class, 'index'])->name('entries');
        Route::get('/entries/{entry}/bill', [FinanceController::class, 'bill'])->middleware('throttle:60,1')->name('bill');
        Route::get('/report', [FinanceController::class, 'report'])->name('report');
        Route::get('/report.csv', [FinanceController::class, 'reportCsv'])->middleware('throttle:20,1')->name('report.csv');
    });

    // Recording: the owner and accountant (D114).
    Route::middleware('can:finance.record')->group(function (): void {
        Route::post('/entries', [FinanceController::class, 'store'])->middleware('throttle:60,1')->name('entries.store');
        Route::post('/categories', [FinanceController::class, 'storeCategory'])->name('categories.store');
        Route::put('/categories/{category}', [FinanceController::class, 'updateCategory'])->name('categories.update');
        Route::delete('/categories/{category}', [FinanceController::class, 'destroyCategory'])->name('categories.destroy');
    });

    Route::post('/entries/{entry}/void', [FinanceController::class, 'void'])->middleware('can:finance.void')->name('entries.void');
});
