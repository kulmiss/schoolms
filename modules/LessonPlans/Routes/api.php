<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\LessonPlans\Http\Controllers\PlanController;

Route::prefix('lesson-plans')->name('lessonplans.')->group(function (): void {
    Route::middleware('can:lessonplans.review')->group(function (): void {
        Route::get('/settings', [PlanController::class, 'settings'])->name('settings');
        Route::put('/settings', [PlanController::class, 'saveSettings'])->name('settings.save');
        Route::post('/{plan}/review', [PlanController::class, 'review'])->name('review');
    });

    Route::middleware('can:lessonplans.write')->group(function (): void {
        Route::get('/', [PlanController::class, 'index'])->name('index');
        Route::get('/options', [PlanController::class, 'options'])->name('options');
        Route::post('/', [PlanController::class, 'store'])->middleware('throttle:60,1')->name('store');
        Route::get('/{plan}', [PlanController::class, 'show'])->name('show');
        Route::put('/{plan}', [PlanController::class, 'update'])->name('update');
        Route::post('/{plan}/submit', [PlanController::class, 'submit'])->name('submit');
        Route::delete('/{plan}', [PlanController::class, 'destroy'])->name('destroy');
    });
});
