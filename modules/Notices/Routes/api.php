<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Notices\Http\Controllers\GroupController;
use Modules\Notices\Http\Controllers\NoticeController;

Route::prefix('notices')->name('notices.')->group(function (): void {
    // Every member: notices sent to them (opening one marks it read).
    Route::get('/', [NoticeController::class, 'index'])->name('index');

    Route::middleware('can:notices.send')->group(function (): void {
        Route::get('/sent', [NoticeController::class, 'sent'])->name('sent');
        Route::get('/options', [NoticeController::class, 'options'])->name('options');
        Route::get('/parents', [NoticeController::class, 'parents'])->middleware('throttle:60,1')->name('parents');
        Route::post('/', [NoticeController::class, 'store'])->middleware('throttle:30,1')->name('store');
    });

    // Groups: the office (D127).
    Route::middleware('can:notices.send_all')->prefix('groups')->name('groups.')->group(function (): void {
        Route::get('/', [GroupController::class, 'index'])->name('index');
        Route::post('/', [GroupController::class, 'store'])->name('store');
        Route::get('/people', [GroupController::class, 'people'])->middleware('throttle:60,1')->name('people');
        Route::get('/{group}', [GroupController::class, 'show'])->name('show');
        Route::put('/{group}', [GroupController::class, 'update'])->name('update');
        Route::delete('/{group}', [GroupController::class, 'destroy'])->name('destroy');
        Route::put('/{group}/members', [GroupController::class, 'members'])->name('members');
    });

    // One notice: recipients, the sender and people who see every notice (checked inside).
    Route::get('/{notice}', [NoticeController::class, 'show'])->name('show');
    Route::get('/{notice}/file', [NoticeController::class, 'file'])->middleware('throttle:60,1')->name('file');
    Route::get('/{notice}/readers', [NoticeController::class, 'readers'])->name('readers');
    Route::post('/{notice}/remind', [NoticeController::class, 'remind'])->middleware('throttle:10,1')->name('remind');
});
