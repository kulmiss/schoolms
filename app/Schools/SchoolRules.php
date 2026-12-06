<?php

declare(strict_types=1);

namespace App\Schools;

use DateTimeZone;
use Illuminate\Validation\Rule;

/**
 * Validation rules for a school's basic settings (used by sign-up and settings).
 */
final class SchoolRules
{
    public const DATE_FORMATS = ['DD/MM/YYYY', 'MM/DD/YYYY', 'YYYY-MM-DD', 'DD.MM.YYYY'];

    public const CALENDARS = ['gregorian', 'ethiopian'];

    public const LOCALES = ['en'];

    /**
     * @return list<string>
     */
    public static function currencies(): array
    {
        $list = config('currencies', []);

        return is_array($list) ? array_values(array_filter(array_keys($list), is_string(...))) : [];
    }

    public static function isCountry(mixed $code): bool
    {
        return is_string($code)
            && preg_match('/^[A-Z]{2}$/', $code) === 1
            && DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $code) !== [];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function basics(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'min:2', 'max:120'],
            'country' => [$required, 'string', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! self::isCountry($value)) {
                    $fail(__('Choose a valid country.'));
                }
            }],
            'currency' => [$required, 'string', Rule::in(self::currencies())],
            'timezone' => [$required, 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'calendar' => [$required, 'string', Rule::in(self::CALENDARS)],
            'locale' => ['sometimes', 'string', Rule::in(self::LOCALES)],
            'date_format' => ['sometimes', 'string', Rule::in(self::DATE_FORMATS)],
            'week_start' => ['sometimes', 'integer', 'between:0,6'],
            'weekend_days' => ['sometimes', 'array', 'max:3'],
            'weekend_days.*' => ['integer', 'between:0,6', 'distinct'],
            // Main colour on report cards, ID cards and certificates: "#1E40AF", or empty for the default.
            'brand_color' => ['sometimes', 'nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }
}
