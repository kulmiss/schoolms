<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Imports\Http\Controllers\ImportController;

Route::middleware('can:imports.use')->group(function (): void {
    Route::get('/imports', [ImportController::class, 'index'])->name('imports.index');
    Route::get('/imports/{type}/template', [ImportController::class, 'template'])->name('imports.template');
    Route::post('/imports/{type}', [ImportController::class, 'upload'])->middleware('throttle:20,1,imports')->name('imports.upload');
    Route::get('/import-batches/{batch}', [ImportController::class, 'show'])->name('imports.show');
    Route::post('/import-batches/{batch}/run', [ImportController::class, 'run'])->middleware('throttle:10,1,imports-run')->name('imports.run');
    Route::delete('/import-batches/{batch}', [ImportController::class, 'destroy'])->name('imports.destroy');
});
