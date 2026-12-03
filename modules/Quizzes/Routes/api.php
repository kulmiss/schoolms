<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Quizzes\Http\Controllers\BankController;
use Modules\Quizzes\Http\Controllers\QuizController;
use Modules\Quizzes\Http\Controllers\TakeController;

Route::prefix('quizzes')->name('quizzes.')->group(function (): void {
    // Students and their parents (checked inside: the student themself, or a parent).
    Route::get('/portal/{student}', [TakeController::class, 'portal'])->name('portal');
    Route::post('/{quiz}/start', [TakeController::class, 'start'])->middleware('throttle:30,1')->name('start');
    Route::get('/attempts/{attempt}', [TakeController::class, 'show'])->name('attempts.show');
    Route::put('/attempts/{attempt}/answers', [TakeController::class, 'save'])->middleware('throttle:120,1')->name('attempts.save');
    Route::post('/attempts/{attempt}/submit', [TakeController::class, 'submit'])->middleware('throttle:30,1')->name('attempts.submit');
    Route::post('/attempts/{attempt}/left', [TakeController::class, 'left'])->middleware('throttle:120,1')->name('attempts.left');

    Route::middleware('can:quizzes.create')->group(function (): void {
        Route::get('/', [QuizController::class, 'index'])->name('index');
        Route::get('/options', [QuizController::class, 'options'])->name('options');
        Route::post('/', [QuizController::class, 'store'])->middleware('throttle:30,1')->name('store');
        Route::get('/bank', [BankController::class, 'index'])->name('bank.index');
        Route::post('/bank', [BankController::class, 'store'])->middleware('throttle:60,1')->name('bank.store');
        Route::put('/bank/{question}', [BankController::class, 'update'])->name('bank.update');
        Route::delete('/bank/{question}', [BankController::class, 'destroy'])->name('bank.destroy');
        Route::get('/{quiz}', [QuizController::class, 'show'])->name('show');
        Route::put('/{quiz}', [QuizController::class, 'update'])->name('update');
        Route::delete('/{quiz}', [QuizController::class, 'destroy'])->name('destroy');
        Route::get('/{quiz}/results', [QuizController::class, 'results'])->name('results');
    });
});
