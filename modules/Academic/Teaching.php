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

    /**
     * Does this staff member teach this subject in this section? A class teacher teaches every
     * subject of the section; a subject teacher their subject (an assignment with no subject: all).
     * With no subject, any teaching in the section counts.
     */
    public function teaches(?int $membershipId, Section $section, ?int $subjectId): bool
    {
        if ($membershipId === null) {
            return false;
        }

        if ($section->class_teacher_id === $membershipId) {
            return true;
        }

        return TeacherAssignment::query()->where('membership_id', $membershipId)->where('section_id', $section->id)
            ->when($subjectId !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('subject_id')->orWhere('subject_id', $subjectId)))
            ->exists();
    }
}
