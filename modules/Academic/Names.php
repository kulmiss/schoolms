<?php

declare(strict_types=1);

namespace Modules\Academic;

use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;

/**
 * Names that must be unique among the items in use (not counting the recycle bin).
 * Case does not matter: "grade 1" and "Grade 1" are the same name.
 */
final class Names
{
    public static function classTaken(string $name, ?int $except = null): bool
    {
        return SchoolClass::query()
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])
            ->exists();
    }

    public static function sectionTaken(int $classId, ?int $branchId, string $name, ?int $except = null): bool
    {
        return Section::query()
            ->where('class_id', $classId)
            ->where(fn ($q) => $branchId === null ? $q->whereNull('branch_id') : $q->where('branch_id', $branchId))
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])
            ->exists();
    }

    public static function subjectCodeTaken(string $code, ?int $except = null): bool
    {
        return Subject::query()
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->where('code', mb_strtoupper(trim($code)))
            ->exists();
    }
}
