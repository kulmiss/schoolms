<?php

declare(strict_types=1);

namespace Modules\Students\Dashboard;

use App\Access\Access;
use App\Dashboard\DashboardWidget;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Modules\Academic\Models\AcademicYear;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * Students in the school (students.view_all): how many are placed in a class now, joined and left in the last
 * 30 days, and how many were placed at the end of each of the last 12 months (this month: today; no school year
 * on that day: no value).
 * Archived students (recycle bin) are not counted.
 */
final class EnrolmentWidget implements DashboardWidget
{
    public const MONTHS = 12;

    public function __construct(
        private readonly Access $access,
        private readonly CurrentSchool $context,
    ) {}

    public function order(): int
    {
        return 5;
    }

    public function widget(User $viewer): ?array
    {
        if (! $this->access->can($viewer, 'students.view_all')) {
            return null;
        }

        $school = $this->context->get() ?? abort(404);
        $today = CarbonImmutable::parse(CarbonImmutable::now($school->timezone)->toDateString());
        $from = $today->subDays(29)->toDateString();
        $labels = [];
        $values = [];

        for ($m = $today->startOfMonth()->subMonthsNoOverflow(self::MONTHS - 1); $m->lte($today); $m = $m->addMonthNoOverflow()) {
            $end = $m->endOfMonth()->min($today)->toDateString();
            $labels[] = $m->format('Y-m');
            // No school year on that day (a long holiday): a gap, not a fall to zero.
            $inYear = AcademicYear::query()->where('starts_on', '<=', $end)->where('ends_on', '>=', $end)->exists();
            $values[] = $inYear ? $this->placedOn($end) : null;
        }

        $joined = Student::query()->whereBetween('admitted_on', [$from, $today->toDateString()])->count();
        $left = Student::query()->whereNotNull('left_on')->whereBetween('left_on', [$from, $today->toDateString()])->count();

        return [
            'kind' => 'stats',
            'title' => 'students.dash.title',
            'items' => [
                ['label' => 'students.dash.now', 'value' => $this->placedOn($today->toDateString()), 'unit' => 'count', 'link' => '/students'],
                ['label' => 'students.dash.joined', 'value' => $joined, 'unit' => 'count'],
                ['label' => 'students.dash.left', 'value' => $left, 'unit' => 'count', 'tone' => $left > 0 ? 'warn' : 'good'],
            ],
            'chart' => ['kind' => 'line', 'unit' => 'count', 'label_type' => 'month', 'labels' => $labels,
                'series' => [['key' => 'students', 'label' => 'students.dash.placed', 'values' => $values]]],
        ];
    }

    /** Students placed in a class on that day (each student once). */
    private function placedOn(string $day): int
    {
        return Enrollment::query()->where('starts_on', '<=', $day)->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $day))
            ->whereIn('student_id', Student::query()->select('id'))
            ->distinct()->count('student_id');
    }
}
