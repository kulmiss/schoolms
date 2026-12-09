<?php

declare(strict_types=1);

namespace Modules\Payroll\Tests;

use InvalidArgumentException;
use Modules\Payroll\PayCalculator;
use PHPUnit\Framework\TestCase;

/** Pay maths in cents (D154, D155). */
final class PayCalculatorTest extends TestCase
{
    public function test_a_full_month_with_allowances_and_deductions(): void
    {
        // Basic 50,000.00; housing 5,000.00; transport 10% of basic; tax 10% of gross; pension 5% of basic capped at 2,000.00; union 200.00.
        $pay = PayCalculator::pay(5_000_000, 22, 0, [
            ['name' => 'Housing', 'kind' => 'allowance', 'method' => 'fixed', 'value' => 500_000, 'cap' => null],
            ['name' => 'Tax', 'kind' => 'deduction', 'method' => 'gross', 'value' => 1000, 'cap' => null],
            ['name' => 'Transport', 'kind' => 'allowance', 'method' => 'basic', 'value' => 1000, 'cap' => null],
            ['name' => 'Pension', 'kind' => 'deduction', 'method' => 'basic', 'value' => 500, 'cap' => 200_000],
            ['name' => 'Union', 'kind' => 'deduction', 'method' => 'fixed', 'value' => 20_000, 'cap' => null],
        ]);

        $this->assertSame(0, $pay['cut']);
        $this->assertSame(6_000_000, $pay['gross']);
        // Allowances first, then deductions, each in their own order.
        $this->assertSame([['Housing', 500_000], ['Transport', 500_000], ['Tax', 600_000], ['Pension', 200_000], ['Union', 20_000]],
            array_map(fn (array $l): array => [$l['name'], $l['amount']], $pay['lines']));
        $this->assertSame(820_000, $pay['deductions']);
        $this->assertSame(5_180_000, $pay['net']);
    }

    public function test_the_absence_cut_rounds_half_up_and_never_passes_the_working_days(): void
    {
        // 3 unpaid days of 21: 1,000.00 × 3 ÷ 21 = 142.857… → 142.86.
        $this->assertSame(14_286, PayCalculator::pay(100_000, 21, 3, [])['cut']);
        // Exactly half a cent rounds up: 1 cent × 1 ÷ 2 = 0.5 → 1.
        $this->assertSame(1, PayCalculator::pay(1, 2, 1, [])['cut']);
        // More unpaid days than working days: the whole basic, no more.
        $this->assertSame(100_000, PayCalculator::pay(100_000, 20, 25, [])['cut']);
        $this->assertSame(0, PayCalculator::pay(100_000, 20, 25, [])['gross']);
        // A month with no working days cuts nothing.
        $this->assertSame(0, PayCalculator::pay(100_000, 0, 3, [])['cut']);
        // Tax on the lower gross after the cut.
        $pay = PayCalculator::pay(2_200_000, 22, 2, [['name' => 'Tax', 'kind' => 'deduction', 'method' => 'gross', 'value' => 1000, 'cap' => null]]);
        $this->assertSame([200_000, 2_000_000, 200_000, 1_800_000], [$pay['cut'], $pay['gross'], $pay['deductions'], $pay['net']]);
    }

    public function test_deductions_bigger_than_the_pay_show_a_negative_net(): void
    {
        $pay = PayCalculator::pay(10_000, 20, 20, [['name' => 'Loan', 'kind' => 'deduction', 'method' => 'fixed', 'value' => 5_000, 'cap' => null]]);
        $this->assertSame(-5_000, $pay['net']);
    }

    public function test_bad_input(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PayCalculator::pay(100, 20, 0, [['name' => 'Odd', 'kind' => 'allowance', 'method' => 'gross', 'value' => 100, 'cap' => null]]);
    }

    public function test_negative_amounts_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PayCalculator::pay(-1, 20, 0, []);
    }
}
