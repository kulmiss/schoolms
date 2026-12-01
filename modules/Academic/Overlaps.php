<?php

declare(strict_types=1);

namespace Modules\Academic;

use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Term;

/**
 * Date ranges that may not overlap (both ends included).
 */
final class Overlaps
{
    public static function year(string $from, string $to, ?int $except = null): bool
    {
        return AcademicYear::query()
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->where('starts_on', '<=', $to)
            ->where('ends_on', '>=', $from)
            ->exists();
    }

    public static function term(int $yearId, string $from, string $to, ?int $except = null): bool
    {
        return Term::query()
            ->where('academic_year_id', $yearId)
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->where('starts_on', '<=', $to)
            ->where('ends_on', '>=', $from)
            ->exists();
    }
}
