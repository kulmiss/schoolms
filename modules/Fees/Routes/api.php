<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Fees\Http\Controllers\DiscountController;
use Modules\Fees\Http\Controllers\FeeController;
use Modules\Fees\Http\Controllers\PaymentController;

// Already behind sign-in, the chosen school, staff security and this module's ON/OFF switch.
Route::prefix('fees')->name('fees.')->group(function (): void {
    Route::middleware('can:fees.view')->group(function (): void {
        Route::get('/setup', [FeeController::class, 'setup'])->name('setup');
        Route::get('/students', [FeeController::class, 'search'])->name('search');
        Route::get('/students/{student}', [FeeController::class, 'account'])->name('account');
        Route::get('/payments/{payment}/receipt', [PaymentController::class, 'receipt'])->middleware('throttle:60,1')->name('receipt');
    });

    Route::post('/students/{student}/payments', [PaymentController::class, 'store'])->middleware(['can:fees.collect', 'throttle:60,1'])->name('payments.store');
    Route::post('/payments/{payment}/void', [PaymentController::class, 'void'])->middleware('can:fees.void')->name('payments.void');

    Route::middleware('can:fees.manage')->group(function (): void {
        Route::post('/types', [FeeController::class, 'storeType'])->name('types.store');
        Route::put('/types/{type}', [FeeController::class, 'updateType'])->name('types.update');
        Route::delete('/types/{type}', [FeeController::class, 'destroyType'])->name('types.destroy');
        Route::put('/plans', [FeeController::class, 'savePlan'])->name('plans.save');
        Route::post('/charge-year', [FeeController::class, 'chargeYear'])->name('charge-year');
        Route::post('/students/{student}/charges', [FeeController::class, 'addCharge'])->name('charges.store');
        Route::patch('/charges/{charge}', [FeeController::class, 'moveCharge'])->name('charges.move');
        Route::post('/charges/{charge}/cancel', [FeeController::class, 'cancelCharge'])->name('charges.cancel');
    });

    // Discounts, scholarships, sibling rule, late fees: Basic and Pro plans (feature "fees.discounts").
    Route::middleware('feature:fees.discounts')->group(function (): void {
        Route::get('/rules', [DiscountController::class, 'rules'])->middleware('can:fees.view')->name('rules');
        Route::middleware('can:fees.discount')->group(function (): void {
            Route::post('/students/{student}/discounts', [DiscountController::class, 'store'])->name('discounts.store');
            Route::post('/discounts/{discount}/end', [DiscountController::class, 'end'])->name('discounts.end');
        });
        // Only the owner sets the sibling rule (D93): no role gets this right by default, and the owner is checked inside too.
        Route::put('/rules/sibling', [DiscountController::class, 'siblingRule'])->middleware('can:fees.sibling_rule')->name('rules.sibling');
        Route::middleware('can:fees.manage')->group(function (): void {
            Route::put('/rules/late-fee', [DiscountController::class, 'lateFeeRule'])->name('rules.late-fee');
            Route::post('/late-fees/apply', [DiscountController::class, 'applyLateFees'])->name('late-fees.apply');
            Route::post('/charges/{charge}/waive', [DiscountController::class, 'waive'])->name('charges.waive');
        });
    });
});
