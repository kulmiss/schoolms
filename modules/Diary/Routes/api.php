<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Diary\Http\Controllers\DiaryController;

Route::prefix('diary')->name('diary.')->group(function (): void {
    // The student and their parents (checked inside).
    Route::get('/portal/{student}', [DiaryController::class, 'portal'])->name('portal');

    Route::middleware('can:diary.manage')->group(function (): void {
        Route::get('/visibility', [DiaryController::class, 'visibility'])->name('visibility');
        Route::put('/visibility', [DiaryController::class, 'saveVisibility'])->name('visibility.save');
    });

    Route::middleware('can:diary.write')->group(function (): void {
        Route::get('/', [DiaryController::class, 'index'])->name('index');
        Route::get('/options', [DiaryController::class, 'options'])->name('options');
        Route::post('/', [DiaryController::class, 'store'])->middleware('throttle:120,1')->name('store');
        Route::put('/{entry}', [DiaryController::class, 'update'])->name('update');
        Route::delete('/{entry}', [DiaryController::class, 'destroy'])->name('destroy');
    });
});
