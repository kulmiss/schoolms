<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Staff\Http\Controllers\StaffController;

Route::middleware('can:staff.view')->group(function (): void {
    Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
    Route::get('/staff/{membership}', [StaffController::class, 'show'])->name('staff.show');
    Route::get('/staff-documents/{document}/download', [StaffController::class, 'download'])->name('staff-documents.download');
    // Bank details: kept by whoever has the "staff.bank" edit right (the accountant by default).
    Route::put('/staff/{membership}/bank', [StaffController::class, 'updateBank'])->name('staff.bank');
});

Route::middleware('can:staff.manage')->group(function (): void {
    Route::put('/staff/{membership}', [StaffController::class, 'update'])->name('staff.update');
    Route::post('/staff/{membership}/documents', [StaffController::class, 'storeDocument'])->middleware('throttle:20,1,staff-uploads')->name('staff.documents.store');
    Route::delete('/staff-documents/{document}', [StaffController::class, 'destroyDocument'])->name('staff-documents.destroy');
});
