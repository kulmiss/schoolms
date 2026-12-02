<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Attendance\Http\Controllers\SheetController;
use Modules\Attendance\Http\Controllers\StatusController;
use Modules\Attendance\Http\Controllers\TodayController;

Route::prefix('attendance')->name('attendance.')->group(function (): void {
    Route::middleware('can:attendance.view')->group(function (): void {
        Route::get('/sections', [SheetController::class, 'sections'])->name('sections');
        Route::get('/sheet', [SheetController::class, 'show'])->name('sheet.show');
        // Who may save is decided per list (class teacher, lesson teacher, the office), see AttendanceBook.
        Route::put('/sheet', [SheetController::class, 'update'])->middleware('throttle:60,1')->name('sheet.update');
        Route::get('/statuses', [StatusController::class, 'index'])->name('statuses.index');
    });

    Route::get('/today', TodayController::class)->middleware('can:attendance.take')->name('today');

    Route::middleware('can:attendance.manage')->group(function (): void {
        Route::post('/statuses', [StatusController::class, 'store'])->name('statuses.store');
        Route::patch('/statuses/{status}', [StatusController::class, 'update'])->name('statuses.update');
        Route::delete('/statuses/{status}', [StatusController::class, 'destroy'])->name('statuses.destroy');
        Route::put('/mode', [StatusController::class, 'mode'])->name('mode');
    });
});
