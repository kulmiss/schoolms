<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Exams\Http\Controllers\ChangeRequestController;
use Modules\Exams\Http\Controllers\ExamController;
use Modules\Exams\Http\Controllers\MarkController;
use Modules\Exams\Http\Controllers\ParentResultsController;
use Modules\Exams\Http\Controllers\PromotionController;
use Modules\Exams\Http\Controllers\ReportCardController;
use Modules\Exams\Http\Controllers\SetupController;

// Already behind sign-in, the chosen school, staff security and this module's ON/OFF switch.
Route::prefix('exams')->name('exams.')->group(function (): void {
    // Portal: parents of the child or the student themself (rights and child checked inside).
    Route::prefix('portal')->name('portal.')->group(function (): void {
        Route::get('/{student}', [ParentResultsController::class, 'show'])->name('show');
        Route::get('/{student}/report-cards/{card}', [ParentResultsController::class, 'reportCard'])->middleware('throttle:30,1')->name('card');
    });

    Route::middleware('can:exams.view')->group(function (): void {
        Route::get('/setup', [SetupController::class, 'show'])->name('setup');
        Route::get('/', [ExamController::class, 'index'])->name('index');
        Route::get('/results', [MarkController::class, 'results'])->name('results');
        Route::get('/report-cards', [ReportCardController::class, 'index'])->name('cards.index');
        Route::get('/report-cards/pdf', [ReportCardController::class, 'pdf'])->middleware('throttle:30,1')->name('cards.pdf');
        // Who may prepare, comment or decide is checked inside (class teacher, office, principal).
        Route::post('/report-cards/prepare', [ReportCardController::class, 'prepare'])->name('cards.prepare');
        Route::patch('/report-cards/{card}', [ReportCardController::class, 'comment'])->name('cards.comment');
        Route::post('/report-cards/approve', [ReportCardController::class, 'approve'])->name('cards.approve');
        Route::post('/report-cards/reopen', [ReportCardController::class, 'reopen'])->name('cards.reopen');
        Route::post('/report-cards/publish', [ReportCardController::class, 'publish'])->name('cards.publish');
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

    // The whole-school check is inside (a branch-only right is not enough).
    Route::middleware('can:exams.promote')->group(function (): void {
        Route::get('/promotion', [PromotionController::class, 'show'])->name('promotion.show');
        Route::post('/promotion', [PromotionController::class, 'store'])->name('promotion.store');
        Route::post('/promotion/{run}/prepare', [PromotionController::class, 'prepare'])->name('promotion.prepare');
        Route::patch('/promotion/{run}', [PromotionController::class, 'decide'])->name('promotion.decide');
        Route::post('/promotion/{run}/apply', [PromotionController::class, 'apply'])->name('promotion.apply');
        Route::delete('/promotion/{run}', [PromotionController::class, 'destroy'])->name('promotion.destroy');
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
