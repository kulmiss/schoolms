<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Attendance\Reports;
use Modules\Calendar\SchoolCalendar;
use Modules\Students\Families;
use Modules\Students\Models\Student;

/** One child's attendance for a month, for the portal: their parents or the student themself. */
final class ParentAttendanceController extends Controller
{
    public function __construct(
        private readonly Families $families,
        private readonly Reports $reports,
        private readonly SchoolCalendar $calendar,
    ) {}

    public function show(Request $request, Student $student): JsonResponse
    {
        $this->families->mayView($this->currentUser($request), $student->id) || abort(404);
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $today = $this->calendar->today();
        $month = CarbonImmutable::parse(($data['month'] ?? substr($today, 0, 7)).'-01');
        $from = $month->toDateString();
        $to = min($month->endOfMonth()->toDateString(), $today);
        $days = $from > $today ? collect() : $this->reports->studentDays($student, $from, $to);

        return response()->json([
            'month' => $month->format('Y-m'),
            'totals' => Reports::totals($days),
            'days' => $days->map(fn (array $d): array => ['date' => $d['date'], 'kind' => $d['kind'], 'name' => $d['name'], 'color' => $d['color']])
                ->values()->all(),
        ]);
    }
}
