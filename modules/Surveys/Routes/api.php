<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Surveys\Http\Controllers\SurveyController;

Route::prefix('surveys')->name('surveys.')->group(function (): void {
    // Parents it was sent to (checked inside).
    Route::get('/mine', [SurveyController::class, 'mine'])->name('mine');
    Route::get('/{survey}/form', [SurveyController::class, 'form'])->name('form');
    Route::post('/{survey}/answer', [SurveyController::class, 'answer'])->middleware('throttle:20,1')->name('answer');

    Route::middleware('can:surveys.manage')->group(function (): void {
        Route::get('/', [SurveyController::class, 'index'])->name('index');
        Route::get('/options', [SurveyController::class, 'options'])->name('options');
        Route::post('/', [SurveyController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::get('/{survey}', [SurveyController::class, 'show'])->name('show');
        Route::put('/{survey}', [SurveyController::class, 'update'])->name('update');
        Route::post('/{survey}/send', [SurveyController::class, 'send'])->middleware('throttle:10,1')->name('send');
        Route::delete('/{survey}', [SurveyController::class, 'destroy'])->name('destroy');
        Route::get('/{survey}/results', [SurveyController::class, 'results'])->name('results');
    });
});
