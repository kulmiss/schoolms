<?php

declare(strict_types=1);

namespace Tests\Unit\Money;

use App\Money\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class MoneyTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: int|null}>
     */
    public static function parsed(): array
    {
        return [
            'whole' => ['1250', 'USD', 125000],
            'one decimal' => ['1250.5', 'USD', 125050],
            'two decimals' => ['0.05', 'USD', 5],
            'spaces' => [' 12.30 ', 'USD', 1230],
            'too many decimals' => ['1.005', 'USD', null],
            'no decimals currency' => ['1250', 'UGX', 1250],
            'decimals refused for UGX' => ['1250.5', 'UGX', null],
            'three decimals' => ['1.005', 'KWD', 1005],
            'negative' => ['-5', 'USD', null],
            'comma' => ['1,250', 'USD', null],
            'exponent' => ['1e3', 'USD', null],
            'empty' => ['', 'USD', null],
            'dot only' => ['.', 'USD', null],
            'trailing dot' => ['5.', 'USD', null],
            'zero' => ['0', 'USD', 0],
            'largest' => ['9999999999.99', 'USD', 999_999_999_999],
            'too large' => ['10000000000', 'USD', null],
        ];
    }

    #[DataProvider('parsed')]
    public function test_amounts_are_read_exactly(string $text, string $currency, ?int $minor): void
    {
        $this->assertSame($minor, Money::parse($text, $currency));
    }

    public function test_amounts_are_written_exactly(): void
    {
        $this->assertSame('1250.50', Money::toDecimal(125050, 'USD'));
        $this->assertSame('0.05', Money::toDecimal(5, 'USD'));
        $this->assertSame('-0.05', Money::toDecimal(-5, 'USD'));
        $this->assertSame('1250', Money::toDecimal(1250, 'UGX'));
        $this->assertSame('0.001', Money::toDecimal(1, 'KWD'));
        $this->assertSame('1,234,567.89 KES', Money::format(123456789, 'KES'));
        $this->assertSame('-1,000 UGX', Money::format(-1000, 'UGX'));
        $this->assertSame('0.00 ETB', Money::format(0, 'ETB'));
        // Every written amount reads back the same.
        foreach ([0, 1, 99, 100, 123456789, Money::MAX] as $minor) {
            $this->assertSame($minor, Money::parse(Money::toDecimal($minor, 'USD'), 'USD'));
        }
    }

    public function test_percentages_round_half_up_in_whole_units(): void
    {
        $this->assertSame(1000, Money::percentOf(10000, 1000));     // 10% of 100.00
        $this->assertSame(1, Money::percentOf(10, 500));            // 5% of 0.10 = 0.005 → 0.01
        $this->assertSame(0, Money::percentOf(9, 500));             // 0.0045 → 0.00
        $this->assertSame(3333, Money::percentOf(10000, 3333));
        $this->assertSame(Money::MAX, Money::percentOf(Money::MAX, 10000));
        $this->expectException(InvalidArgumentException::class);
        Money::percentOf(-1, 100);
    }

    public function test_unknown_currencies_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::decimals('XXX');
    }
}
