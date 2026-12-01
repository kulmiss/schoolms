<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Academic\Http\Controllers\ClassController;
use Modules\Academic\Http\Controllers\SampleController;
use Modules\Academic\Http\Controllers\SubjectController;
use Modules\Academic\Http\Controllers\TeacherController;
use Modules\Academic\Http\Controllers\YearController;

// Loaded by AcademicServiceProvider behind the school security stack (see ModuleServiceProvider).
Route::prefix('academic')->name('academic.')->group(function (): void {
    Route::middleware('can:academic.view')->group(function (): void {
        Route::get('/years', [YearController::class, 'index'])->name('years.index');
        Route::get('/classes', [ClassController::class, 'index'])->name('classes.index');
        Route::get('/subjects', [SubjectController::class, 'index'])->name('subjects.index');
        Route::get('/teachers/{membership}/assignments', [TeacherController::class, 'show'])->name('teachers.show');
    });

    Route::middleware('can:academic.manage')->group(function (): void {
        Route::post('/years', [YearController::class, 'store'])->name('years.store');
        Route::put('/years/{year}', [YearController::class, 'update'])->name('years.update');
        Route::delete('/years/{year}', [YearController::class, 'destroy'])->name('years.destroy');
        Route::post('/years/{year}/current', [YearController::class, 'setCurrent'])->name('years.current');
        Route::post('/years/{year}/archive', [YearController::class, 'archive'])->name('years.archive');
        Route::post('/years/{year}/unarchive', [YearController::class, 'unarchive'])->name('years.unarchive');
        Route::post('/years/{year}/terms', [YearController::class, 'storeTerm'])->name('terms.store');
        Route::put('/terms/{term}', [YearController::class, 'updateTerm'])->name('terms.update');
        Route::delete('/terms/{term}', [YearController::class, 'destroyTerm'])->name('terms.destroy');

        Route::post('/classes', [ClassController::class, 'store'])->name('classes.store');
        Route::put('/classes/{class}', [ClassController::class, 'update'])->name('classes.update');
        Route::delete('/classes/{class}', [ClassController::class, 'destroy'])->name('classes.destroy');
        Route::put('/classes/{class}/subjects', [ClassController::class, 'setSubjects'])->name('classes.subjects');
        Route::post('/classes/{class}/sections', [ClassController::class, 'storeSection'])->name('sections.store');
        Route::put('/sections/{section}', [ClassController::class, 'updateSection'])->name('sections.update');
        Route::delete('/sections/{section}', [ClassController::class, 'destroySection'])->name('sections.destroy');

        Route::post('/subjects', [SubjectController::class, 'store'])->name('subjects.store');
        Route::post('/sample', [SampleController::class, 'store'])->name('sample.store');
        Route::delete('/sample', [SampleController::class, 'destroy'])->name('sample.destroy');
        Route::put('/teachers/{membership}/assignments', [TeacherController::class, 'update'])->name('teachers.update');
        Route::put('/subjects/{subject}', [SubjectController::class, 'update'])->name('subjects.update');
        Route::delete('/subjects/{subject}', [SubjectController::class, 'destroy'])->name('subjects.destroy');
    });
});
