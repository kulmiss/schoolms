<?php

declare(strict_types=1);

namespace App\Money;

use InvalidArgumentException;

/**
 * Money is stored as whole minor units in a BIGINT (1250 = 12.50 in USD, 1250 = 1,250 in UGX,
 * 1250 = 1.250 in KWD). The number of decimals per currency comes from config/currencies.php
 * (ISO 4217 via CLDR), the same data the browser uses. No floats anywhere.
 */
final class Money
{
    /** The most a single amount may be: 999 999 999 999 minor units (still exact in JavaScript). */
    public const MAX = 999_999_999_999;

    public static function decimals(string $currency): int
    {
        $decimals = config('currencies.'.$currency);

        if (! is_int($decimals)) {
            throw new InvalidArgumentException("Unknown currency [$currency].");
        }

        return $decimals;
    }

    /**
     * "1250.5" → 125050 (USD). Returns null for anything that is not a plain amount with at most
     * the currency's decimals: no signs, no thousands separators, no exponents.
     */
    public static function parse(string $text, string $currency): ?int
    {
        $decimals = self::decimals($currency);
        $text = trim($text);
        $pattern = $decimals === 0 ? '/^(\d{1,15})$/' : '/^(\d{1,15})(?:\.(\d{1,'.$decimals.'}))?$/';

        if (preg_match($pattern, $text, $m) !== 1) {
            return null;
        }

        $fraction = str_pad($m[2] ?? '', $decimals, '0');
        $minor = (int) ltrim($m[1].$fraction, '0');

        return $minor > self::MAX ? null : $minor;
    }

    /** 125050 → "1250.50" (USD): the plain form the app sends and receives. */
    public static function toDecimal(int $minor, string $currency): string
    {
        $decimals = self::decimals($currency);
        $sign = $minor < 0 ? '-' : '';
        $digits = str_pad((string) abs($minor), $decimals + 1, '0', STR_PAD_LEFT);

        return $decimals === 0 ? $sign.$digits : $sign.substr($digits, 0, -$decimals).'.'.substr($digits, -$decimals);
    }

    /** 125050 → "1,250.50 USD" for papers (receipts, letters). */
    public static function format(int $minor, string $currency): string
    {
        $plain = self::toDecimal(abs($minor), $currency);
        $parts = explode('.', $plain, 2);
        $whole = $parts[0];
        $fraction = $parts[1] ?? null;
        // Thousands with commas, by hand: number_format() would go through a float.
        $grouped = strrev(implode(',', str_split(strrev($whole), 3)));

        return ($minor < 0 ? '-' : '').$grouped.($fraction === null ? '' : '.'.$fraction).' '.$currency;
    }

    /**
     * A percentage of an amount, rounded half up to whole minor units, in integers only.
     * $basisPoints: 100 = 1%, 10000 = 100%.
     */
    public static function percentOf(int $minor, int $basisPoints): int
    {
        if ($minor < 0 || $basisPoints < 0) {
            throw new InvalidArgumentException('Amounts and percentages must not be negative.');
        }

        return intdiv($minor * $basisPoints + 5000, 10000);
    }
}
