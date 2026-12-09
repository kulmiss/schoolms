<?php

declare(strict_types=1);

namespace Modules\Students;

use App\Access\Access;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;

/**
 * Which students a person may see (D64).
 *
 * - "students.view_all" (leaders, office, owner): every student.
 * - Everyone else with "students.view" (teachers): only students who are in one of
 *   their sections this school year: sections they are class teacher of, and
 *   sections they teach (teacher_assignments).
 */
final class StudentScope
{
    /** @var array<int, array{all: bool, sections: list<int>, class_teacher: list<int>}> */
    private array $memo = [];

    /** The request the memo belongs to (long-lived objects must never reuse an old answer). */
    private ?int $request = null;

    public function __construct(private readonly Access $access) {}

    public function seesAll(User $user): bool
    {
        return $this->load($user)['all'];
    }

    /**
     * Section ids whose students the person may see (empty when they see all).
     *
     * @return list<int>
     */
    public function sectionIds(User $user): array
    {
        return $this->load($user)['sections'];
    }

    /**
     * Sections the person is class teacher of.
     *
     * @return list<int>
     */
    public function classTeacherSectionIds(User $user): array
    {
        return $this->load($user)['class_teacher'];
    }

    /**
     * Limits a student query to the students the person may see.
     *
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    public function apply(Builder $query, User $user): Builder
    {
        if ($this->seesAll($user)) {
            return $query;
        }

        $sections = $this->sectionIds($user);
        $year = Enrollments::currentYear();

        if ($sections === [] || $year === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('enrollments', fn (Builder $e) => $e
            ->whereIn('section_id', $sections)
            ->where('academic_year_id', $year->id)
            ->whereNull('ends_on'));
    }

    public function canSee(User $user, Student $student): bool
    {
        return $this->seesAll($user) || $this->apply(Student::query()->whereKey($student->id), $user)->exists();
    }

    /** A guardian is visible when at least one of their students is. */
    public function canSeeGuardian(User $user, Guardian $guardian): bool
    {
        return $this->seesAll($user)
            || $this->apply(Student::query()->whereHas('guardianLinks', fn (Builder $l) => $l->where('guardian_id', $guardian->id)), $user)->exists();
    }

    /** True when the student is in a section the person is class teacher of, this year. */
    public function isClassTeacherOf(User $user, Student $student): bool
    {
        $sections = $this->classTeacherSectionIds($user);
        $year = Enrollments::currentYear();

        return $sections !== [] && $year !== null && Enrollment::query()
            ->where('student_id', $student->id)
            ->where('academic_year_id', $year->id)
            ->whereNull('ends_on')
            ->whereIn('section_id', $sections)
            ->exists();
    }

    public function flush(): void
    {
        $this->memo = [];
    }

    /**
     * @return array{all: bool, sections: list<int>, class_teacher: list<int>}
     */
    private function load(User $user): array
    {
        $request = spl_object_id(request());

        if ($this->request !== $request) {
            $this->memo = [];
            $this->request = $request;
        }

        if (isset($this->memo[$user->id])) {
            return $this->memo[$user->id];
        }

        $membership = $this->access->membership($user);
        $all = $this->access->can($user, 'students.view_all');
        $classTeacher = $membership === null ? [] : array_values(array_map(intval(...), Section::query()->where('class_teacher_id', $membership->id)->pluck('id')->all()));
        $taught = $membership === null ? [] : array_map(intval(...), TeacherAssignment::query()->where('membership_id', $membership->id)->pluck('section_id')->all());

        return $this->memo[$user->id] = [
            'all' => $all,
            'sections' => $all ? [] : array_values(array_unique([...$classTeacher, ...$taught])),
            'class_teacher' => $classTeacher,
        ];
    }
}
