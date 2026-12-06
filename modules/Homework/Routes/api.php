<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Homework\Http\Controllers\HomeworkController;

Route::prefix('homework')->name('homework.')->group(function (): void {
    // Portal and files: students, their parents and staff of the class (checked inside).
    Route::get('/portal/{student}', [HomeworkController::class, 'portal'])->name('portal');
    Route::get('/{homework}/file', [HomeworkController::class, 'file'])->middleware('throttle:60,1')->name('file');

    Route::middleware('can:homework.post')->group(function (): void {
        Route::get('/', [HomeworkController::class, 'index'])->name('index');
        Route::get('/options', [HomeworkController::class, 'options'])->name('options');
        Route::post('/', [HomeworkController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::delete('/{homework}', [HomeworkController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('can:homework.manage')->group(function (): void {
        Route::get('/settings', [HomeworkController::class, 'settings'])->name('settings');
        Route::put('/settings', [HomeworkController::class, 'saveSettings'])->name('settings.save');
    });
});
