<?php

declare(strict_types=1);

namespace Modules\Attendance\Portal;

use App\Models\User;
use App\Portal\PortalCard;
use Carbon\CarbonImmutable;
use Modules\Attendance\Reports;
use Modules\Calendar\SchoolCalendar;
use Modules\Students\Models\Student;

/** Parent portal: today's mark and the last 30 days of one child. */
final class AttendanceCard implements PortalCard
{
    public function __construct(
        private readonly Reports $reports,
        private readonly SchoolCalendar $calendar,
    ) {}

    public function order(): int
    {
        return 10;
    }

    public function perChild(): bool
    {
        return true;
    }

    public function card(User $viewer, ?int $studentId, string $audience): ?array
    {
        $student = Student::query()->find($studentId);

        if ($student === null) {
            return null;
        }

        $today = $this->calendar->today();
        $from = CarbonImmutable::parse($today)->subDays(29)->toDateString();
        $days = $this->reports->studentDays($student, $from, $today);
        $mark = $days->get($today);
        $totals = Reports::totals($days);

        $todayLine = $mark !== null
            ? ['label' => 'attendance.portal.today', 'value' => $mark['name'], 'tone' => in_array($mark['kind'], ['absent', 'late'], true) ? 'bad' : 'good']
            : ['label' => 'attendance.portal.today', 'value_key' => $this->calendar->isOpen($today) ? 'attendance.portal.notYet' : 'attendance.portal.noSchool',
                'tone' => 'muted'];

        return [
            'title' => 'attendance.portal.title',
            'lines' => [
                $todayLine,
                ['label' => 'attendance.portal.absent30', 'value' => (string) $totals['absent'], 'tone' => $totals['absent'] > 0 ? 'bad' : 'good'],
                ['label' => 'attendance.portal.late30', 'value' => (string) $totals['late'], 'tone' => $totals['late'] > 0 ? 'bad' : 'good'],
            ],
            'link' => '/portal/attendance/'.$student->ulid,
        ];
    }
}
