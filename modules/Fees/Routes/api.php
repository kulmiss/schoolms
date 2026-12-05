<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Fees\Http\Controllers\ClosingController;
use Modules\Fees\Http\Controllers\CreditController;
use Modules\Fees\Http\Controllers\DebtorController;
use Modules\Fees\Http\Controllers\DiscountController;
use Modules\Fees\Http\Controllers\FeeController;
use Modules\Fees\Http\Controllers\ParentFeesController;
use Modules\Fees\Http\Controllers\PaymentController;

// Already behind sign-in, the chosen school, staff security and this module's ON/OFF switch.
Route::prefix('fees')->name('fees.')->group(function (): void {
    // Parent portal: own children only (checked inside).
    Route::middleware('can:portal.view')->prefix('portal')->name('portal.')->group(function (): void {
        Route::get('/{student}', [ParentFeesController::class, 'show'])->name('show');
        Route::get('/{student}/receipts/{payment}', [ParentFeesController::class, 'receipt'])->middleware('throttle:60,1')->name('receipt');
    });

    Route::middleware('can:fees.view')->group(function (): void {
        Route::get('/setup', [FeeController::class, 'setup'])->name('setup');
        Route::get('/students', [FeeController::class, 'search'])->name('search');
        Route::get('/students/{student}', [FeeController::class, 'account'])->name('account');
        Route::get('/payments/{payment}/receipt', [PaymentController::class, 'receipt'])->middleware('throttle:60,1')->name('receipt');
        Route::get('/waiting', [CreditController::class, 'waiting'])->name('waiting');
        Route::get('/lock', [CreditController::class, 'lock'])->name('lock');
        Route::get('/debtors', [DebtorController::class, 'index'])->name('debtors');
        Route::get('/debtors.csv', [DebtorController::class, 'csv'])->middleware('throttle:20,1')->name('debtors.csv');
        Route::get('/reminders', [DebtorController::class, 'reminders'])->name('reminders');
        Route::get('/collection', [DebtorController::class, 'collection'])->name('collection');
        // Everyone's closings for people who may reopen a day; otherwise only one's own (D112).
        Route::get('/closings', [ClosingController::class, 'index'])->name('closings');
    });

    // Cashier daily closing: the cashier's own day (D110, D111).
    Route::middleware('can:fees.collect')->group(function (): void {
        Route::get('/closing', [ClosingController::class, 'day'])->name('closing.day');
        Route::post('/closing', [ClosingController::class, 'close'])->name('closing.close');
    });
    Route::post('/closings/{closing}/reopen', [ClosingController::class, 'reopen'])->middleware('can:fees.reopen_day')->name('closings.reopen');

    // Extra money and refunds: the owner decides (D92, D108). No role has this right by default; the owner is checked inside too.
    Route::middleware('can:fees.approve_money')->group(function (): void {
        Route::post('/payments/{payment}/advance/approve', [CreditController::class, 'approveAdvance'])->name('advance.approve');
        Route::post('/payments/{payment}/advance/refuse', [CreditController::class, 'refuseAdvance'])->name('advance.refuse');
        Route::post('/refunds/{refund}/decide', [CreditController::class, 'decideRefund'])->name('refunds.decide');
    });
    // The fee lock hides results: the owner decides (D109). No role has this right by default; the owner is checked inside too.
    Route::put('/lock', [CreditController::class, 'saveLock'])->middleware('can:fees.lock')->name('lock.save');
    Route::post('/refunds/{refund}/paid', [CreditController::class, 'paidOut'])->middleware('can:fees.collect')->name('refunds.paid');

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
        Route::post('/students/{student}/refunds', [CreditController::class, 'requestRefund'])->name('refunds.store');
        Route::put('/reminders/schedule', [DebtorController::class, 'saveSchedule'])->name('reminders.schedule');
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
