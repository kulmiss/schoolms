<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Students\Http\Controllers\GuardianController;
use Modules\Students\Http\Controllers\StudentController;
use Modules\Students\Http\Controllers\StudentFileController;

Route::middleware(['can:students.view', 'students.scope'])->group(function (): void {
    Route::get('/students', [StudentController::class, 'index'])->name('students.index');
    Route::get('/students/form-options', [StudentController::class, 'formOptions'])->name('students.form-options');
    Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show');
    Route::get('/guardians', [GuardianController::class, 'search'])->name('guardians.search');
    Route::get('/families', [StudentController::class, 'families'])->name('families.search');
    Route::get('/students/{student}/photo', [StudentFileController::class, 'showPhoto'])->name('students.photo.show');
    Route::get('/student-documents/{document}/download', [StudentFileController::class, 'download'])->name('student-documents.download');
});

Route::middleware(['can:students.manage', 'students.scope'])->group(function (): void {
    Route::post('/students', [StudentController::class, 'store'])->name('students.store');
    Route::put('/students/{student}', [StudentController::class, 'update'])->name('students.update');
    Route::delete('/students/{student}', [StudentController::class, 'destroy'])->name('students.destroy');
    Route::post('/students/{student}/leave', [StudentController::class, 'leave'])->name('students.leave');
    Route::post('/students/{student}/rejoin', [StudentController::class, 'rejoin'])->name('students.rejoin');
    Route::post('/students/{student}/enrollments', [StudentController::class, 'enroll'])->name('students.enroll');
    Route::put('/students/{student}/subjects', [StudentController::class, 'setSubjects'])->name('students.subjects');
    Route::put('/students/{student}/family', [StudentController::class, 'setFamily'])->name('students.family');

    Route::post('/students/{student}/guardians', [GuardianController::class, 'store'])->name('students.guardians.store');
    Route::put('/student-guardians/{link}', [GuardianController::class, 'updateLink'])->name('student-guardians.update');
    Route::delete('/student-guardians/{link}', [GuardianController::class, 'destroyLink'])->name('student-guardians.destroy');
    Route::put('/guardians/{guardian}', [GuardianController::class, 'update'])->name('guardians.update');

    // Uploads: at most 20 a minute per person.
    Route::middleware('throttle:20,1,student-uploads')->group(function (): void {
        Route::post('/students/{student}/photo', [StudentFileController::class, 'storePhoto'])->name('students.photo.store');
        Route::post('/students/{student}/documents', [StudentFileController::class, 'storeDocument'])->name('students.documents.store');
    });
    Route::delete('/students/{student}/photo', [StudentFileController::class, 'destroyPhoto'])->name('students.photo.destroy');
    Route::put('/students/{student}/medical', [StudentFileController::class, 'updateMedical'])->name('students.medical');
    Route::delete('/student-documents/{document}', [StudentFileController::class, 'destroyDocument'])->name('student-documents.destroy');
});
