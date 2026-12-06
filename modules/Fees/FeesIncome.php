<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Finance\IncomeSource;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\Refund;

/**
 * Fees in the income vs expenses report (D117): receipts (not void) by the month they were paid,
 * and money given back by the month it went out.
 */
final class FeesIncome implements IncomeSource
{
    public function lines(string $from, string $to): array
    {
        $month = 'substr(cast(paid_on as char(10)), 1, 7)';
        $received = Payment::query()->whereNull('voided_at')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)
            ->selectRaw("$month as ym, sum(amount) as total")->groupBy('ym')->pluck('total', 'ym');
        $givenBack = Refund::query()->where('status', 'paid')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)
            ->selectRaw("$month as ym, sum(amount) as total")->groupBy('ym')->pluck('total', 'ym');

        return [
            ['key' => 'fees_received', 'label' => 'fees.income.received', 'name' => (string) __('Fees received'),
                'months' => $received->map(fn ($v): int => (int) $v)->all()],
            ['key' => 'fees_given_back', 'label' => 'fees.income.givenBack', 'name' => (string) __('Fees given back'),
                'months' => $givenBack->map(fn ($v): int => -(int) $v)->all()],
        ];
    }
}
