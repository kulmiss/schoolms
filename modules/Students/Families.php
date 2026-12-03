<?php

declare(strict_types=1);

namespace Modules\Students;

use App\Access\Access;
use App\Models\User;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;

/**
 * Who the parents of students are, as people who can sign in (a guardian with an account). Used
 * to tell parents about their own children only. Students and guardians in the recycle bin are
 * left out.
 */
final class Families
{
    public function __construct(private readonly Access $access) {}

    /** The student record of this person, when they sign in as a student (not in the recycle bin). */
    public function selfStudentId(int $userId): ?int
    {
        $id = Student::query()->where('user_id', $userId)->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * May this person see this child's portal pages? A parent (portal.view) of the child, or, when
     * allowed, the student themself (portal.self).
     */
    public function mayView(User $user, int $studentId, bool $allowSelf = true): bool
    {
        return ($this->access->can($user, 'portal.view') && $this->isParentOf($user->id, $studentId))
            || ($allowSelf && $this->access->can($user, 'portal.self') && $this->selfStudentId($user->id) === $studentId);
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, list<int>> student id => user ids of their parents
     */
    public function parentsByStudent(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $students = Student::query()->whereIn('id', array_values(array_unique($studentIds)))->pluck('id');
        $links = StudentGuardian::query()->whereIn('student_id', $students)->get(['student_id', 'guardian_id']);
        $users = Guardian::query()->whereIn('id', $links->pluck('guardian_id')->unique())->whereNotNull('user_id')->pluck('user_id', 'id');
        $parents = [];

        foreach ($links as $link) {
            $user = $users->get($link->guardian_id);

            if ($user !== null) {
                $parents[$link->student_id][] = (int) $user;
            }
        }

        return array_map(fn (array $ids): array => array_values(array_unique($ids)), $parents);
    }

    /**
     * The children of this person as a parent with an account (not in the recycle bin).
     *
     * @return list<int> student ids
     */
    public function childrenOf(int $userId): array
    {
        $guardians = Guardian::query()->where('user_id', $userId)->select('id');

        return array_values(Student::query()->whereIn('id', StudentGuardian::query()->whereIn('guardian_id', $guardians)->select('student_id'))
            ->orderBy('first_name')->orderBy('id')->pluck('id')->map(intval(...))->all());
    }

    public function isParentOf(int $userId, int $studentId): bool
    {
        return in_array($studentId, $this->childrenOf($userId), true);
    }

    /**
     * @param  list<int>  $studentIds
     * @return list<int> user ids of the parents of any of these students
     */
    public function parentsOf(array $studentIds): array
    {
        return array_values(array_unique(array_merge([], ...array_values($this->parentsByStudent($studentIds)))));
    }
}
