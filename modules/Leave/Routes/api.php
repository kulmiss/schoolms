<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Leave\Http\Controllers\LeaveController;

Route::prefix('leave')->name('leave.')->group(function (): void {
    Route::middleware('can:leave.approve')->group(function (): void {
        Route::get('/requests', [LeaveController::class, 'index'])->name('index');
        Route::get('/types', [LeaveController::class, 'types'])->name('types');
        Route::post('/types', [LeaveController::class, 'addType'])->name('types.store');
        Route::put('/types/{type}', [LeaveController::class, 'saveType'])->name('types.update');
        Route::post('/{leave}/decide', [LeaveController::class, 'decide'])->name('decide');
    });

    Route::middleware('can:leave.request')->group(function (): void {
        Route::get('/mine', [LeaveController::class, 'mine'])->name('mine');
        Route::post('/', [LeaveController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::post('/{leave}/cancel', [LeaveController::class, 'cancel'])->name('cancel');
    });
});
