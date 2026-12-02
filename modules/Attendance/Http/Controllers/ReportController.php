<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Attendance\AttendanceBook;
use Modules\Attendance\Models\AttendanceSession;
use Modules\Attendance\Reports;
use Modules\Calendar\SchoolCalendar;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Students\StudentScope;
use Modules\Timetable\Models\TimetableEntry;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Attendance reports: one student's year, a class's month (also as CSV), the school's day.
 */
final class ReportController extends Controller
{
    /** A month in the longest school calendar (Ethiopian 30 days + a margin). */
    private const MAX_RANGE_DAYS = 45;

    public function __construct(
        private readonly Access $access,
        private readonly AttendanceBook $book,
        private readonly Reports $reports,
        private readonly SchoolCalendar $calendar,
        private readonly StudentScope $scope,
    ) {}

    public function student(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);

        if (! $this->access->can($user, 'attendance.manage') && ! $this->scope->canSee($user, $student)) {
            abort(404);
        }

        $ulid = $request->query('year');
        $years = AcademicYear::query()->whereIn('id', Enrollment::query()->where('student_id', $student->id)->select('academic_year_id'))
            ->orderByDesc('starts_on')->get();
        $year = is_string($ulid) && $ulid !== '' ? $years->firstWhere('ulid', $ulid) : ($years->firstWhere('is_current', true) ?? $years->first());

        return response()->json([
            'years' => $years->map(fn (AcademicYear $y): array => ['id' => $y->ulid, 'name' => $y->name])->values()->all(),
            'report' => $year === null ? null : $this->reports->studentYear($student, $year),
        ]);
    }

    public function month(Request $request): JsonResponse
    {
        [$section, $from, $to] = $this->monthTarget($request);

        return response()->json(['section' => ['id' => $section->ulid, 'label' => $section->label()], 'from' => $from, 'to' => $to]
            + $this->reports->month($section, $from, $to));
    }

    /** The same month as a CSV file (opens in Excel; UTF-8 with BOM). */
    public function monthCsv(Request $request): StreamedResponse
    {
        [$section, $from, $to] = $this->monthTarget($request);
        $data = $this->reports->month($section, $from, $to);
        $name = str($section->label())->slug()->append("-attendance-$from.csv")->toString();

        return response()->streamDownload(function () use ($data): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\u{FEFF}");
            fputcsv($out, [__('Name'), __('Number'), ...array_map(fn (string $d): string => Carbon::parse($d)->format('d/m'), $data['days']),
                __('Present'), __('Absent'), __('Late'), __('Excused'), __('Rate %')], escape: '');

            foreach ($data['students'] as $row) {
                $cells = array_map(fn (mixed $c): string => is_array($c) ? $c['code'] : ($c === 'out' ? '-' : ''), array_values($row['cells']));
                fputcsv($out, [self::safe($row['name']), self::safe((string) $row['number']), ...$cells,
                    $row['totals']['present'], $row['totals']['absent'], $row['totals']['late'], $row['totals']['excused'], $row['totals']['rate'] ?? ''], escape: '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Every class on one day: is attendance taken, and how many of each mark. */
    public function day(Request $request): JsonResponse
    {
        $date = (string) ($request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? $this->calendar->today());
        $mode = $this->book->mode();
        $year = AcademicYear::query()->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->first();
        $taken = AttendanceSession::query()->where('on_date', $date)->where('version', '>', 0)->get();
        $counts = $this->book->countsFor($taken);
        $sessions = $taken->groupBy('section_id');
        $lessons = $mode === 'period' && $year !== null
            ? TimetableEntry::query()->where('academic_year_id', $year->id)->where('weekday', CarbonImmutable::parse($date)->dayOfWeek)
                ->selectRaw('section_id, count(distinct period_id) as n')->groupBy('section_id')->pluck('n', 'section_id')
            : collect();

        $open = $this->calendar->openOnDay($date);
        $rows = Section::query()->with(['schoolClass', 'classTeacher.user'])->get()
            ->sortBy(fn (Section $s): string => sprintf('%08d %s', $s->schoolClass->sort ?? 0, $s->label()))
            ->map(function (Section $s) use ($open, $mode, $sessions, $lessons, $counts): array {
                $taken = $sessions->get($s->id, collect());
                $daily = $taken->firstWhere('slot', 0);

                return [
                    'section' => ['id' => $s->ulid, 'label' => $s->label()],
                    'class_teacher' => $s->classTeacher?->user?->name,
                    'open' => $open($s->branch_id),
                    'taken' => $mode === 'daily' ? $daily !== null : null,
                    'counts' => $mode === 'daily' && $daily !== null ? $counts[$daily->id] : null,
                    'lessons' => $mode === 'period' ? ['planned' => (int) $lessons->get($s->id, 0), 'taken' => $taken->where('slot', '>', 0)->count()] : null,
                ];
            })->values();

        return response()->json(['date' => $date, 'mode' => $mode, 'open' => $year !== null && $this->calendar->isOpen($date), 'data' => $rows->all()]);
    }

    /**
     * @return array{0: Section, 1: string, 2: string}
     */
    private function monthTarget(Request $request): array
    {
        $data = $request->validate([
            'section' => ['required', 'string'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = (string) $data['from'];
        $to = (string) $data['to'];

        if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > self::MAX_RANGE_DAYS) {
            throw ValidationException::withMessages(['to' => __('Choose one month at a time.')]);
        }

        $section = Section::query()->with('schoolClass')->where('ulid', $data['section'])->first();

        if ($section === null || ! $this->book->canSee($this->user($request), $section)) {
            abort(404);
        }

        return [$section, $from, $to];
    }

    private function user(Request $request): User
    {
        return $this->currentUser($request);
    }

    /** A cell starting with = + - @ would run as a formula in Excel: it is kept as text. */
    private static function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
