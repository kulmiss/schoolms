<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Attendance\Http\Controllers\CardController;
use Modules\Attendance\Http\Controllers\ParentAttendanceController;
use Modules\Attendance\Http\Controllers\ReportController;
use Modules\Attendance\Http\Controllers\ScanController;
use Modules\Attendance\Http\Controllers\SheetController;
use Modules\Attendance\Http\Controllers\StaffAttendanceController;
use Modules\Attendance\Http\Controllers\StatusController;
use Modules\Attendance\Http\Controllers\TodayController;

Route::prefix('attendance')->name('attendance.')->group(function (): void {
    // Portal: parents of the child or the student themself (rights and child checked inside).
    Route::get('/portal/{student}', [ParentAttendanceController::class, 'show'])->name('portal.show');

    Route::middleware('can:attendance.view')->group(function (): void {
        Route::get('/sections', [SheetController::class, 'sections'])->name('sections');
        Route::get('/sheet', [SheetController::class, 'show'])->name('sheet.show');
        // Who may save is decided per list (class teacher, lesson teacher, the office), see AttendanceBook.
        Route::put('/sheet', [SheetController::class, 'update'])->middleware('throttle:60,1')->name('sheet.update');
        Route::get('/statuses', [StatusController::class, 'index'])->name('statuses.index');
        Route::get('/students/{student}', [ReportController::class, 'student'])->name('report.student');
        Route::get('/month', [ReportController::class, 'month'])->name('report.month');
        Route::get('/month.csv', [ReportController::class, 'monthCsv'])->middleware('throttle:30,1')->name('report.month.csv');
    });

    Route::get('/today', TodayController::class)->middleware('can:attendance.take')->name('today');

    Route::middleware('can:attendance.manage')->group(function (): void {
        Route::post('/statuses', [StatusController::class, 'store'])->name('statuses.store');
        Route::patch('/statuses/{status}', [StatusController::class, 'update'])->name('statuses.update');
        Route::delete('/statuses/{status}', [StatusController::class, 'destroy'])->name('statuses.destroy');
        Route::put('/settings', [StatusController::class, 'settings'])->name('settings');
        Route::get('/day', [ReportController::class, 'day'])->name('report.day');

        // QR cards and the gate kiosk (Basic and Pro).
        Route::middleware('feature:attendance.qr')->group(function (): void {
            Route::get('/cards', [CardController::class, 'students'])->name('cards.students');
            Route::get('/cards/staff', [CardController::class, 'staff'])->middleware('feature:attendance.staff')->name('cards.staff');
            Route::post('/cards/renew', [CardController::class, 'renew'])->name('cards.renew');
            Route::post('/scan', ScanController::class)->middleware('throttle:240,1')->name('scan');
        });

        Route::get('/staff', [StaffAttendanceController::class, 'day'])->middleware('feature:attendance.staff')->name('staff.day');
    });

    // Staff check in and out themselves (Basic and Pro).
    Route::middleware(['can:attendance.checkin', 'feature:attendance.staff'])->group(function (): void {
        Route::get('/staff/me', [StaffAttendanceController::class, 'mine'])->name('staff.mine');
        Route::post('/staff/me', [StaffAttendanceController::class, 'check'])->middleware('throttle:20,1')->name('staff.check');
    });
});
