<?php

declare(strict_types=1);

namespace Modules\Notices;

use App\Access\DefaultRoles;
use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\Role;
use Modules\Academic\Models\Section;
use Modules\Notices\Models\NoticeGroupMember;
use Modules\Students\Enrollments;
use Modules\Students\Families;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * Turns the targets of a notice into the people it reaches: staff, parents (guardians with an
 * account) and students with their own account. Only active members of the school are kept.
 * A person reached in several ways gets it once (staff first, then parent, then student).
 */
final class Audience
{
    public const KINDS = ['school', 'class', 'section', 'group', 'parent', 'staff'];

    public function __construct(private readonly Families $families) {}

    /**
     * @param  list<array{kind: string, id: int|null}>  $targets
     * @return array<int, string> user id => parent|student|staff
     */
    public function resolve(array $targets, bool $toParents, bool $toStudents, bool $toStaff): array
    {
        $students = [];
        $staff = [];
        $parents = [];

        foreach ($targets as $target) {
            match ($target['kind']) {
                'school' => (function () use (&$students, &$staff, $toStaff): void {
                    $students = [...$students, ...Student::query()->where('status', 'active')->pluck('id')->map(intval(...))->all()];
                    $staff = $toStaff ? [...$staff, ...$this->staff()] : $staff;
                })(),
                'class' => $students = [...$students, ...$this->inSections(array_values(Section::query()->where('class_id', $target['id'])->pluck('id')->map(intval(...))->all()))],
                'section' => $students = [...$students, ...$this->inSections([(int) $target['id']])],
                'group' => (function () use (&$students, &$staff, $target): void {
                    $members = NoticeGroupMember::query()->where('notice_group_id', $target['id'])->get(['student_id', 'membership_id']);
                    $students = [...$students, ...$members->pluck('student_id')->filter()->map(intval(...))->all()];
                    $staff = [...$staff, ...Membership::query()->whereIn('id', $members->pluck('membership_id')->filter())->pluck('user_id')->map(intval(...))->all()];
                })(),
                'parent' => $parents[] = (int) $target['id'],
                'staff' => $staff = [...$staff, ...$this->staff()],
                default => throw new \InvalidArgumentException("Unknown notice target [{$target['kind']}]."),
            };
        }

        $students = array_values(array_unique($students));
        $out = [];

        foreach ($staff as $user) {
            $out[$user] ??= 'staff';
        }

        foreach ([...$parents, ...($toParents ? $this->families->parentsOf($students) : [])] as $user) {
            $out[$user] ??= 'parent';
        }

        if ($toStudents && $students !== []) {
            foreach (Student::query()->whereIn('id', $students)->whereNotNull('user_id')->pluck('user_id') as $user) {
                $out[(int) $user] ??= 'student';
            }
        }

        // Only people who are active members of this school now.
        $active = Membership::query()->where('status', Membership::STATUS_ACTIVE)->whereIn('user_id', array_keys($out))->pluck('user_id')
            ->map(intval(...))->flip();

        return array_filter($out, fn (int $user): bool => $active->has($user), ARRAY_FILTER_USE_KEY);
    }

    /**
     * Students placed in these sections now (current school year, not moved out).
     *
     * @param  list<int>  $sections
     * @return list<int>
     */
    private function inSections(array $sections): array
    {
        $year = Enrollments::currentYear();

        if ($year === null || $sections === []) {
            return [];
        }

        return array_values(Enrollment::query()->where('academic_year_id', $year->id)->whereIn('section_id', $sections)->whereNull('ends_on')
            ->whereIn('student_id', Student::query()->select('id'))->pluck('student_id')->map(intval(...))->all());
    }

    /**
     * Every member with a staff role (any role but parent or student; custom roles count as staff).
     *
     * @return list<int> user ids
     */
    private function staff(): array
    {
        $roles = Role::query()->where(fn ($q) => $q->whereNull('key')->orWhereNotIn('key', [DefaultRoles::PARENT, DefaultRoles::STUDENT]))->select('id');
        $memberships = MembershipRole::query()->whereIn('role_id', $roles)->select('membership_id');

        return array_values(Membership::query()->whereIn('id', $memberships)->pluck('user_id')->map(intval(...))->all());
    }
}
