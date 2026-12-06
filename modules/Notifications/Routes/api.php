<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Notifications\Http\Controllers\NotificationController;
use Modules\Notifications\Http\Controllers\SchoolNotificationController;

Route::prefix('notifications')->name('notifications.')->group(function (): void {
    // Every member: their own notifications and choices.
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::get('/unread', [NotificationController::class, 'unread'])->name('unread');
    Route::post('/read-all', [NotificationController::class, 'readAll'])->name('read-all');
    Route::post('/{notification}/read', [NotificationController::class, 'read'])->name('read');
    Route::get('/preferences', [NotificationController::class, 'preferences'])->name('preferences');
    Route::put('/preferences', [NotificationController::class, 'setPreference'])->name('preferences.save');
    Route::post('/push', [NotificationController::class, 'subscribe'])->middleware('throttle:20,1')->name('push.subscribe');
    Route::delete('/push', [NotificationController::class, 'unsubscribe'])->name('push.unsubscribe');

    Route::middleware('can:notifications.manage')->group(function (): void {
        Route::get('/school', [SchoolNotificationController::class, 'show'])->name('school');
        Route::put('/school', [SchoolNotificationController::class, 'update'])->name('school.save');
    });

    // Owner only (right with no role defaults + owner check inside): the school's own SMS account.
    Route::middleware('can:notifications.provider')->group(function (): void {
        Route::put('/school/provider', [SchoolNotificationController::class, 'saveProvider'])->name('school.provider');
        Route::delete('/school/provider', [SchoolNotificationController::class, 'removeProvider'])->name('school.provider.remove');
    });
});
