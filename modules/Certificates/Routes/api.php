<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Certificates\Http\Controllers\CertificateController;

// Already behind sign-in, the chosen school, staff security and this module's ON/OFF switch.
Route::prefix('certificates')->name('certificates.')->group(function (): void {
    Route::middleware('can:certificates.view')->group(function (): void {
        Route::get('/', [CertificateController::class, 'index'])->name('index');
        Route::get('/templates', [CertificateController::class, 'templates'])->name('templates');
        Route::get('/pdf', [CertificateController::class, 'pdf'])->middleware('throttle:30,1')->name('pdf');
    });

    Route::middleware('can:certificates.issue')->group(function (): void {
        Route::get('/students', [CertificateController::class, 'students'])->name('students');
        Route::get('/preview', [CertificateController::class, 'preview'])->middleware('throttle:30,1')->name('preview');
        Route::post('/', [CertificateController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::post('/{issue}/revoke', [CertificateController::class, 'revoke'])->name('revoke');
    });

    Route::middleware('can:certificates.manage')->group(function (): void {
        Route::post('/templates', [CertificateController::class, 'storeTemplate'])->name('templates.store');
        Route::put('/templates/{template}', [CertificateController::class, 'updateTemplate'])->name('templates.update');
        Route::delete('/templates/{template}', [CertificateController::class, 'destroyTemplate'])->name('templates.destroy');
    });
});
