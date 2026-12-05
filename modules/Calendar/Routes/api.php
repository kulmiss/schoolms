<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Calendar\Http\Controllers\CalendarController;

Route::prefix('calendar')->name('calendar.')->group(function (): void {
    Route::get('/', [CalendarController::class, 'index'])->middleware('can:calendar.view')->name('index');

    Route::middleware('can:calendar.manage')->group(function (): void {
        Route::post('/holidays', [CalendarController::class, 'storeHoliday'])->name('holidays.store');
        Route::put('/holidays/{holiday}', [CalendarController::class, 'updateHoliday'])->name('holidays.update');
        Route::delete('/holidays/{holiday}', [CalendarController::class, 'destroyHoliday'])->name('holidays.destroy');
        Route::post('/events', [CalendarController::class, 'storeEvent'])->name('events.store');
        Route::put('/events/{event}', [CalendarController::class, 'updateEvent'])->name('events.update');
        Route::delete('/events/{event}', [CalendarController::class, 'destroyEvent'])->name('events.destroy');
    });
});
