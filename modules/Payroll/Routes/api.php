<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Payroll\Http\Controllers\RunController;
use Modules\Payroll\Http\Controllers\SetupController;

Route::prefix('payroll')->name('payroll.')->group(function (): void {
    // Own payslips (D156); the PDF checks inside (the person once approved, or the owner).
    Route::get('/mine', [RunController::class, 'mine'])->middleware('can:payroll.own')->name('mine');
    Route::get('/payslips/{payslip}/pdf', [RunController::class, 'pdf'])->middleware('throttle:60,1')->name('payslips.pdf');

    // Owner only (D153): the right has no role defaults, and each action checks for the owner again.
    Route::middleware('can:payroll.manage')->group(function (): void {
        Route::get('/items', [SetupController::class, 'items'])->name('items');
        Route::post('/items', [SetupController::class, 'addItem'])->name('items.store');
        Route::put('/items/{item}', [SetupController::class, 'saveItem'])->name('items.update');
        Route::get('/staff', [SetupController::class, 'staff'])->name('staff');
        Route::put('/staff/{membership}', [SetupController::class, 'savePerson'])->name('staff.update');
        Route::get('/runs', [RunController::class, 'index'])->name('runs');
        Route::post('/runs', [RunController::class, 'store'])->name('runs.store');
        Route::get('/runs/{run}', [RunController::class, 'show'])->name('runs.show');
        Route::post('/runs/{run}/refresh', [RunController::class, 'refresh'])->name('runs.refresh');
        Route::post('/runs/{run}/approve', [RunController::class, 'approve'])->name('runs.approve');
        Route::delete('/runs/{run}', [RunController::class, 'destroy'])->name('runs.destroy');
        Route::put('/payslips/{payslip}', [RunController::class, 'extraDays'])->name('payslips.update');
    });
});
