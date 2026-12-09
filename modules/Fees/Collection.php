<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Models\User;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Students\StudentScope;

/**
 * Collected vs owed for one school year, per class (the class the student was last placed in that
 * year). Cancelled fees are left out; discounts lower what is charged. Whole minor units.
 */
final class Collection
{
    public function __construct(
        private readonly StudentScope $scope,
    ) {}

    /**
     * @return array{classes: list<array{name: string|null, students: int, charged: int, collected: int, owed: int, overdue: int}>,
     *     totals: array{students: int, charged: int, collected: int, owed: int, overdue: int}}
     */
    public function forYear(User $user, AcademicYear $year, string $today): array
    {
        $visible = $this->scope->apply(Student::query(), $user)->select('students.id');
        $lines = StudentCharge::query()->where('academic_year_id', $year->id)->whereNull('cancelled_at')->whereIn('student_id', $visible)
            ->selectRaw('student_id, sum(cast(amount as signed) - discount) as charged, sum(paid) as collected,'
                .' sum(case when date(due_on) < ? then cast(amount as signed) - discount - paid else 0 end) as overdue', [$today])
            ->groupBy('student_id')->get();
        // The last placement of each student in that year (one light query, no models).
        $sectionOf = Enrollment::query()->where('academic_year_id', $year->id)->orderBy('starts_on')->orderBy('id')
            ->pluck('section_id', 'student_id');
        $classOfSection = Section::query()->pluck('class_id', 'id');
        $classes = SchoolClass::query()->get()->keyBy('id');
        $classOf = $sectionOf->map(fn ($section): ?SchoolClass => $classes->get((int) ($classOfSection[(int) $section] ?? 0)))->all();

        $groups = [];

        foreach ($lines as $line) {
            $class = $classOf[(int) $line->getAttribute('student_id')] ?? null;
            $key = $class === null ? 'none' : 'c'.$class->id;
            $groups[$key] ??= ['name' => $class?->name, 'sort' => $class === null ? PHP_INT_MAX : $class->sort, 'id' => $class === null ? PHP_INT_MAX : $class->id,
                'students' => 0, 'charged' => 0, 'collected' => 0, 'owed' => 0, 'overdue' => 0];
            $charged = (int) $line->getAttribute('charged');
            $collected = (int) $line->getAttribute('collected');
            $groups[$key]['students']++;
            $groups[$key]['charged'] += $charged;
            $groups[$key]['collected'] += $collected;
            $groups[$key]['owed'] += $charged - $collected;
            $groups[$key]['overdue'] += (int) $line->getAttribute('overdue');
        }

        usort($groups, fn (array $a, array $b): int => [$a['sort'], $a['id']] <=> [$b['sort'], $b['id']]);
        $classes = array_map(fn (array $g): array => ['name' => $g['name'], 'students' => $g['students'], 'charged' => $g['charged'],
            'collected' => $g['collected'], 'owed' => $g['owed'], 'overdue' => $g['overdue']], $groups);
        $total = function (string $k) use ($classes): int {
            $sum = 0;

            foreach ($classes as $c) {
                $sum += $c[$k];
            }

            return $sum;
        };

        return ['classes' => $classes, 'totals' => ['students' => $total('students'), 'charged' => $total('charged'),
            'collected' => $total('collected'), 'owed' => $total('owed'), 'overdue' => $total('overdue')]];
    }
}
