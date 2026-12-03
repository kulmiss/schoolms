<?php

declare(strict_types=1);

namespace Modules\Academic;

use Modules\Academic\Models\Section;
use Modules\Academic\Models\TeacherAssignment;

/** Which sections a staff member teaches: the ones they are class teacher of, or teach a subject in. */
final class Teaching
{
    /**
     * @return list<int> section ids
     */
    public function sectionsOf(?int $membershipId): array
    {
        if ($membershipId === null) {
            return [];
        }

        return array_values(array_unique(array_map(intval(...), [
            ...Section::query()->where('class_teacher_id', $membershipId)->pluck('id')->all(),
            ...TeacherAssignment::query()->where('membership_id', $membershipId)->pluck('section_id')->all(),
        ])));
    }
}
