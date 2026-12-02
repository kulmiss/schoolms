<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Exams\Http\Controllers\ChangeRequestController;
use Modules\Exams\Http\Controllers\ExamController;
use Modules\Exams\Http\Controllers\MarkController;
use Modules\Exams\Http\Controllers\SetupController;

// Already behind sign-in, the chosen school, staff security and this module's ON/OFF switch.
Route::prefix('exams')->name('exams.')->group(function (): void {
    Route::middleware('can:exams.view')->group(function (): void {
        Route::get('/setup', [SetupController::class, 'show'])->name('setup');
        Route::get('/', [ExamController::class, 'index'])->name('index');
        Route::get('/results', [MarkController::class, 'results'])->name('results');
    });

    Route::middleware('can:exams.enter')->group(function (): void {
        Route::get('/marks', [MarkController::class, 'show'])->name('marks.show');
        Route::put('/marks', [MarkController::class, 'update'])->middleware('throttle:120,1')->name('marks.update');
        Route::get('/{exam}/sheets', [MarkController::class, 'sheets'])->name('sheets');
        Route::post('/change-requests', [ChangeRequestController::class, 'store'])->middleware('throttle:60,1')->name('changes.store');
    });

    Route::get('/change-requests', [ChangeRequestController::class, 'index'])->middleware('can:exams.view')->name('changes.index');

    Route::middleware('can:exams.publish')->group(function (): void {
        Route::post('/change-requests/{change}/approve', [ChangeRequestController::class, 'approve'])->name('changes.approve');
        Route::post('/change-requests/{change}/refuse', [ChangeRequestController::class, 'refuse'])->name('changes.refuse');
        Route::post('/{exam}/publish', [ExamController::class, 'publish'])->name('publish');
        Route::get('/{exam}/missing', [ExamController::class, 'missing'])->name('missing');
    });

    Route::middleware('can:exams.manage')->group(function (): void {
        Route::put('/settings', [SetupController::class, 'settings'])->name('settings');
        Route::put('/years/{year}/term-weights', [SetupController::class, 'termWeights'])->name('term-weights');
        Route::put('/class-scales', [SetupController::class, 'classScale'])->name('class-scales');
        Route::post('/scales', [SetupController::class, 'storeScale'])->name('scales.store');
        Route::put('/scales/{scale}', [SetupController::class, 'updateScale'])->name('scales.update');
        Route::delete('/scales/{scale}', [SetupController::class, 'destroyScale'])->name('scales.destroy');
        Route::post('/types', [SetupController::class, 'storeType'])->name('types.store');
        Route::put('/types/{type}', [SetupController::class, 'updateType'])->name('types.update');
        Route::delete('/types/{type}', [SetupController::class, 'destroyType'])->name('types.destroy');

        Route::post('/', [ExamController::class, 'store'])->name('store');
        Route::patch('/{exam}', [ExamController::class, 'update'])->name('update');
        Route::delete('/{exam}', [ExamController::class, 'destroy'])->name('destroy');
        Route::post('/{exam}/subjects', [ExamController::class, 'storeSubject'])->name('subjects.store');
        Route::patch('/{exam}/subjects/{subject}', [ExamController::class, 'updateSubject'])->name('subjects.update');
        Route::delete('/{exam}/subjects/{subject}', [ExamController::class, 'destroySubject'])->name('subjects.destroy');
        Route::get('/{exam}/admit-cards', [ExamController::class, 'admitCards'])->name('admit-cards');
    });

    Route::get('/{exam}', [ExamController::class, 'show'])->middleware('can:exams.view')->name('show');
});
