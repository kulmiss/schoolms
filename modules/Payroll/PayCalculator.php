<?php

declare(strict_types=1);

namespace Modules\Payroll;

use App\Money\Money;
use InvalidArgumentException;

/**
 * One person's pay for one month, in whole minor units (cents) only (D154, D155).
 *
 *   cut       = basic × unpaid days ÷ working days (half up), unpaid days at most the working days
 *   allowance = fixed, or % of basic (capped)
 *   gross     = basic − cut + allowances
 *   deduction = fixed, % of basic or % of gross (capped)
 *   net       = gross − deductions (may be below 0 in a draft; such a month cannot be approved)
 */
final class PayCalculator
{
    public const METHODS = ['fixed', 'basic', 'gross'];

    /**
     * @param  list<array{name: string, kind: 'allowance'|'deduction', method: string, value: int, cap: int|null}>  $items  in order
     * @return array{cut: int, lines: list<array{name: string, kind: string, amount: int}>, gross: int, deductions: int, net: int}
     */
    public static function pay(int $basic, int $workingDays, int $unpaidDays, array $items): array
    {
        if ($basic < 0 || $workingDays < 0 || $unpaidDays < 0) {
            throw new InvalidArgumentException('Pay amounts and days must not be negative.');
        }

        $unpaid = min($unpaidDays, $workingDays);
        $cut = $workingDays === 0 ? 0 : intdiv($basic * $unpaid * 2 + $workingDays, 2 * $workingDays);
        $lines = [];
        $gross = $basic - $cut;

        foreach ($items as $item) {
            if ($item['kind'] === 'allowance') {
                $amount = self::amount($item, $basic, null);
                $lines[] = ['name' => $item['name'], 'kind' => 'allowance', 'amount' => $amount];
                $gross += $amount;
            }
        }

        $deductions = 0;

        foreach ($items as $item) {
            if ($item['kind'] === 'deduction') {
                $amount = self::amount($item, $basic, $gross);
                $lines[] = ['name' => $item['name'], 'kind' => 'deduction', 'amount' => $amount];
                $deductions += $amount;
            }
        }

        return ['cut' => $cut, 'lines' => $lines, 'gross' => $gross, 'deductions' => $deductions, 'net' => $gross - $deductions];
    }

    /**
     * @param  array{name: string, kind: string, method: string, value: int, cap: int|null}  $item
     */
    private static function amount(array $item, int $basic, ?int $gross): int
    {
        $amount = match ($item['method']) {
            'fixed' => $item['value'],
            'basic' => Money::percentOf($basic, $item['value']),
            'gross' => $gross === null ? throw new InvalidArgumentException('An allowance cannot be a share of gross pay.')
                : Money::percentOf(max(0, $gross), $item['value']),
            default => throw new InvalidArgumentException("Unknown pay method [{$item['method']}]."),
        };

        return $item['cap'] === null ? $amount : min($amount, $item['cap']);
    }
}
