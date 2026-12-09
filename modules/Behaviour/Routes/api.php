<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Behaviour\Http\Controllers\BehaviourController;

Route::prefix('behaviour')->name('behaviour.')->group(function (): void {
    // The student and their parents (checked inside).
    Route::get('/portal/{student}', [BehaviourController::class, 'portal'])->name('portal');

    // Before /{record}, so "settings" and "categories" are not read as a record.
    Route::middleware('can:behaviour.manage')->group(function (): void {
        Route::get('/categories', [BehaviourController::class, 'categories'])->name('categories');
        Route::post('/categories', [BehaviourController::class, 'addCategory'])->name('categories.store');
        Route::put('/categories/{category}', [BehaviourController::class, 'saveCategory'])->name('categories.update');
        Route::get('/settings', [BehaviourController::class, 'settings'])->name('settings');
        Route::put('/settings', [BehaviourController::class, 'saveSettings'])->name('settings.save');
    });
    Route::middleware('can:behaviour.record')->group(function (): void {
        Route::get('/', [BehaviourController::class, 'index'])->name('index');
        Route::get('/options', [BehaviourController::class, 'options'])->name('options');
        Route::get('/sections/{section}/students', [BehaviourController::class, 'students'])->name('students');
        Route::post('/', [BehaviourController::class, 'store'])->middleware('throttle:60,1')->name('store');
        Route::put('/{record}', [BehaviourController::class, 'update'])->name('update');
        Route::delete('/{record}', [BehaviourController::class, 'destroy'])->name('destroy');
    });
});
