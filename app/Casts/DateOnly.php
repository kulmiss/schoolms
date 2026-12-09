<?php

declare(strict_types=1);

namespace App\Casts;

use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * A calendar day with no time, stored as "YYYY-MM-DD" on every database.
 *
 * Laravel's "date" cast stores "YYYY-MM-DD 00:00:00". On SQLite that text is not equal
 * to "YYYY-MM-DD", so "starts_on <= '2026-12-23'" would miss the day itself.
 *
 * @implements CastsAttributes<Carbon, mixed>
 */
final class DateOnly implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null ? null : Carbon::createFromFormat('!Y-m-d', substr((string) $value, 0, 10));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $value;
        }

        throw new InvalidArgumentException("[$key] must be a date (YYYY-MM-DD).");
    }
}
