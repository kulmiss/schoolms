<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Timetable\Http\Controllers\BellController;
use Modules\Timetable\Http\Controllers\GeneratorController;
use Modules\Timetable\Http\Controllers\PortalTimetableController;
use Modules\Timetable\Http\Controllers\SubstitutionController;
use Modules\Timetable\Http\Controllers\TimetableController;

Route::prefix('timetable')->name('timetable.')->group(function (): void {
    // Portal: the student themself or their parents (checked inside).
    Route::get('/portal/{student}', [PortalTimetableController::class, 'show'])->name('portal.show');

    Route::middleware('can:timetable.view')->group(function (): void {
        Route::get('/bells', [BellController::class, 'index'])->name('bells.index');
        Route::get('/sections/{section}', [TimetableController::class, 'section'])->name('section');
        Route::get('/teachers', [TimetableController::class, 'teachers'])->name('teachers');
        Route::get('/teachers/{teacher}', [TimetableController::class, 'teacher'])->name('teacher');
        Route::get('/day', [TimetableController::class, 'day'])->name('day');
        Route::get('/substitutions', [SubstitutionController::class, 'index'])->name('substitutions.index');
        Route::get('/absence', [SubstitutionController::class, 'absence'])->name('absence');
    });

    Route::middleware('can:timetable.manage')->group(function (): void {
        Route::post('/bells', [BellController::class, 'store'])->name('bells.store');
        Route::put('/bells/{schedule}', [BellController::class, 'update'])->name('bells.update');
        Route::delete('/bells/{schedule}', [BellController::class, 'destroy'])->name('bells.destroy');
        Route::post('/bells/{schedule}/periods', [BellController::class, 'storePeriod'])->name('periods.store');
        Route::put('/periods/{period}', [BellController::class, 'updatePeriod'])->name('periods.update');
        Route::delete('/periods/{period}', [BellController::class, 'destroyPeriod'])->name('periods.destroy');

        Route::post('/entries', [TimetableController::class, 'store'])->name('entries.store');
        Route::put('/entries/{entry}', [TimetableController::class, 'update'])->name('entries.update');
        Route::delete('/entries/{entry}', [TimetableController::class, 'destroy'])->name('entries.destroy');

        Route::put('/substitutions', [SubstitutionController::class, 'upsert'])->name('substitutions.upsert');

        // Rules and the automatic generator (Pro).
        Route::middleware('feature:timetable.generator')->group(function (): void {
            Route::get('/rules', [GeneratorController::class, 'rules'])->name('rules');
            Route::put('/rules/settings', [GeneratorController::class, 'updateSettings'])->name('rules.settings');
            Route::put('/rules/teachers/{membership}', [GeneratorController::class, 'updateTeacher'])->name('rules.teacher');
            Route::put('/rules/classes/{class}', [GeneratorController::class, 'updateClass'])->name('rules.class');
            Route::post('/generate', [GeneratorController::class, 'generate'])->middleware('throttle:10,1,timetable-generate')->name('generate');
        });
        Route::delete('/substitutions/{substitution}', [SubstitutionController::class, 'destroy'])->name('substitutions.destroy');
    });
});
