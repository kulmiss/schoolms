<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Carbon\CarbonImmutable;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Term;
use Modules\Calendar\SchoolCalendar;
use Modules\Exams\ExamPlanner;
use Modules\Exams\Grading;
use Modules\Exams\Models\ExamType;

/**
 * Exams for a demo school (Phase 4): in every term of last year and this year,
 * CAT 1 (15%), CAT 2 (15%) and End of term (70%) for school classes, and one
 * "Term review" (100%, words only) for KG classes. Past exams are closed, the
 * running one is open for marks, later ones are drafts.
 */
final class DemoExams
{
    public function __construct(
        private readonly ExamPlanner $planner,
        private readonly Grading $grading,
        private readonly SchoolCalendar $calendar,
    ) {}

    /**
     * @return array{exams: int}
     */
    public function fill(AcademicYear $previous, AcademicYear $current): array
    {
        $this->grading->scales();
        $type = fn (string $name, string $code, int $sort): int => ExamType::query()->create(['name' => $name, 'code' => $code, 'sort' => $sort])->id;
        $types = ['CAT' => $type('CAT', 'CAT', 10), 'EOT' => $type('End of term', 'EOT', 20), 'REV' => $type('Term review', 'REV', 30)];

        $classes = SchoolClass::query()->orderBy('sort')->get();
        $kg = $classes->where('level', 'kg')->values();
        $school = $classes->where('level', '!=', 'kg')->values();
        $today = $this->calendar->today();
        $count = 0;

        foreach ([$previous, $current] as $year) {
            foreach (Term::query()->where('academic_year_id', $year->id)->orderBy('starts_on')->get() as $term) {
                $start = CarbonImmutable::parse($term->starts_on->toDateString());
                $end = CarbonImmutable::parse($term->ends_on->toDateString());
                $plans = [
                    [$school, $types['CAT'], 'CAT 1', 1500, $start->addWeeks(4), 4],
                    [$school, $types['CAT'], 'CAT 2', 1500, $start->addWeeks(9), 4],
                    [$school, $types['EOT'], 'End of term', 7000, $end->subDays(9), 9],
                    [$kg, $types['REV'], 'Term review', 10000, $end->subDays(9), 9],
                ];

                foreach ($plans as [$forClasses, $type, $name, $weight, $from, $days]) {
                    if ($forClasses->isEmpty()) {
                        continue;
                    }

                    // Keep every exam inside its (possibly short) term.
                    $from = $from->max($start)->min($end);
                    $to = $from->addDays($days)->min($end);
                    $exam = $this->planner->create($term, $type, [
                        'name' => $name, 'weight_bp' => $weight, 'starts_on' => $from->toDateString(), 'ends_on' => $to->toDateString(),
                    ], $forClasses);
                    $exam->update(['status' => match (true) {
                        $to->toDateString() < $today => 'closed',
                        $from->toDateString() <= $today => 'open',
                        default => 'draft',
                    }]);
                    $count++;
                }
            }
        }

        return ['exams' => $count];
    }
}
