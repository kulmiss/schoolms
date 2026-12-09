<?php

declare(strict_types=1);

namespace App\Schools;

use App\Models\School;
use Illuminate\Support\Str;

/**
 * Short unique school code from the name, e.g. "Bright Future Academy" -> "BFA".
 * Used in student IDs and username suggestions.
 */
final class SchoolCodes
{
    public function forName(string $name): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', Str::ascii($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = Str::upper(implode('', array_map(fn (string $w): string => $w[0], $words)));
        $base = strlen($initials) >= 2
            ? substr($initials, 0, 6)
            : Str::upper(substr(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($name)) ?: 'SCH', 0, 4));

        if (strlen($base) < 2) {
            $base = 'SCH';
        }

        $code = $base;

        for ($i = 2; School::withTrashed()->where('code', $code)->exists(); $i++) {
            $code = $base.$i;
        }

        return $code;
    }
}
