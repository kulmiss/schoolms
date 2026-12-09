<?php

declare(strict_types=1);

namespace App\Imports;

use App\Calendar\EthiopianDate;
use App\Models\School;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** Reading values people type in spreadsheets, the same way for every importer. */
final class ImportValues
{
    /**
     * A day as "YYYY-MM-DD" (Gregorian). Accepts "YYYY-MM-DD" (always Gregorian; Excel date cells
     * arrive like this) or the school's own date format in the school's calendar (E.C. for Ethiopian schools).
     *
     * @return string|false|null null = empty, false = not a date
     */
    public static function date(?string $value, School $school): string|false|null
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        // A date cell Excel saved as its day number (5 digits = years 1927 to 2173).
        if (preg_match('/^\d{5}$/', $value) === 1) {
            return CarbonImmutable::create(1899, 12, 30)?->addDays((int) $value)->toDateString() ?? false;
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m) === 1) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : false;
        }

        $parts = preg_split('/[\/.\-]/', $value);

        if ($parts === false || count($parts) !== 3 || array_filter($parts, fn (string $p): bool => ! ctype_digit($p)) !== []) {
            return false;
        }

        [$day, $month, $year] = match ($school->date_format) {
            'MM/DD/YYYY' => [(int) $parts[1], (int) $parts[0], (int) $parts[2]],
            'YYYY-MM-DD' => [(int) $parts[2], (int) $parts[1], (int) $parts[0]],
            default => [(int) $parts[0], (int) $parts[1], (int) $parts[2]],
        };

        if ($year < 1000 || $year > 9999) {
            return false;
        }

        if ($school->calendar === 'ethiopian') {
            try {
                return (new EthiopianDate($year, $month, $day))->toGregorian()->toDateString();
            } catch (InvalidArgumentException) {
                return false;
            }
        }

        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : false;
    }

    /** "F", "female", "girl" → female; "M", "male", "boy" → male. */
    public static function gender(?string $value): string|false|null
    {
        $value = mb_strtolower(trim((string) $value));

        return match (true) {
            $value === '' => null,
            in_array($value, ['f', 'female', 'girl', 'woman'], true) => 'female',
            in_array($value, ['m', 'male', 'boy', 'man'], true) => 'male',
            default => false,
        };
    }

    /**
     * A phone number kept as people use it locally, without spaces (same as typed in the app).
     */
    public static function phone(?string $value): string|false|null
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^\+?[0-9 ()\-]{6,20}$/', $value) !== 1) {
            return false;
        }

        return (string) preg_replace('/[^0-9+]/', '', $value);
    }

    /**
     * "Fatuma Ali Hassan" → ["Fatuma Ali", "Hassan"]; one word → [word, ""].
     *
     * @return array{0: string, 1: string}
     */
    public static function splitName(string $name): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        $space = mb_strrpos($name, ' ');

        return $space === false ? [$name, ''] : [mb_substr($name, 0, $space), mb_substr($name, $space + 1)];
    }

    /** Header text → column key: "First name *" → "first_name". */
    public static function headerKey(string $header): string
    {
        $header = mb_strtolower(trim(str_replace(["\u{FEFF}", '*'], '', $header)));

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $header), '_');
    }
}
