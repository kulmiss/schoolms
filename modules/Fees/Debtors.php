<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Models\School;
use App\Models\User;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Models\AcademicYear;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Students\StudentScope;

/**
 * Who owes money (debtors list) and who is due a fee reminder on a day (D96, D113). Only students
 * the person may see. Amounts are whole minor units; every sum is done by the database.
 */
final class Debtors
{
    /** Days late that start each overdue group: 1–30, 31–60, 61–90, 91 and more. */
    public const AGES = [1, 31, 61, 91];

    /** Reminder days: at most 60 days before the due day, at most 365 days late, at most 8 of them. */
    public const REMINDER_MIN = -60;

    public const REMINDER_MAX = 365;

    public const REMINDER_COUNT = 8;

    public function __construct(
        private readonly StudentScope $scope,
        private readonly SchoolSettings $settings,
        private readonly CurrentSchool $context,
    ) {}

    /**
     * Students who owe, most overdue first.
     *
     * @param  array{class?: int|null, section?: int|null, overdue_only?: bool, minimum?: int}  $filters
     * @return array{rows: list<array{student: Student, place: string, owed: int, overdue: int, oldest_due: string|null, ages: list<int>}>, count: int,
     *     totals: array{owed: int, overdue: int, ages: list<int>}}
     */
    public function list(User $user, array $filters, ?int $page = null, int $perPage = 50): array
    {
        $today = $this->today();
        $grouped = $this->grouped($user, $filters, $today);
        // Count and totals in one pass over the grouped lines.
        $sums = DB::query()->fromSub($grouped, 'd')
            ->selectRaw('count(*) as n, coalesce(sum(owed), 0) as owed, coalesce(sum(overdue), 0) as overdue, coalesce(sum(age1), 0) as age1,'
                .' coalesce(sum(age2), 0) as age2, coalesce(sum(age3), 0) as age3, coalesce(sum(age4), 0) as age4')->first();
        $ordered = (clone $grouped)->orderByDesc('overdue')->orderByDesc('owed')->orderBy('student_id');
        $lines = ($page === null ? $ordered : $ordered->forPage($page, $perPage))->get();
        $students = Student::query()->withTrashed()->whereIn('id', $lines->pluck('student_id')->all())->get()->keyBy('id');
        $places = $this->places(array_map(intval(...), $lines->pluck('student_id')->all()));

        $rows = [];

        foreach ($lines as $line) {
            $id = (int) $line->getAttribute('student_id');
            $rows[] = ['student' => $students->get($id) ?? throw new \LogicException('Student missing.'), 'place' => $places[$id] ?? '',
                'owed' => (int) $line->getAttribute('owed'), 'overdue' => (int) $line->getAttribute('overdue'),
                'oldest_due' => $this->day($line->getAttribute('oldest_due')),
                'ages' => [(int) $line->getAttribute('age1'), (int) $line->getAttribute('age2'), (int) $line->getAttribute('age3'), (int) $line->getAttribute('age4')]];
        }

        return ['rows' => $rows, 'count' => (int) ($sums->n ?? 0), 'totals' => ['owed' => (int) ($sums->owed ?? 0), 'overdue' => (int) ($sums->overdue ?? 0),
            'ages' => [(int) ($sums->age1 ?? 0), (int) ($sums->age2 ?? 0), (int) ($sums->age3 ?? 0), (int) ($sums->age4 ?? 0)]]];
    }

    /**
     * Fees due a reminder on that day, per student (D113). A fee is due one when the day is one of
     * the school's reminder days before or after its due day and something is still owed on it.
     * No person = every student (the automatic sending); else the students that person may see.
     *
     * @return list<array{student: Student, place: string, total: int, items: list<array{charge: StudentCharge, balance: int, offset: int}>}>
     */
    public function reminders(?User $user, string $day): array
    {
        $offsets = $this->schedule();

        if ($offsets === []) {
            return [];
        }

        $dues = [];

        foreach ($offsets as $offset) {
            // offset −7 = 7 days before the due day: the fee is due 7 days after this day.
            $dues[Carbon::parse($day)->subDays($offset)->toDateString()] = $offset;
        }

        $charges = StudentCharge::query()->whereIn('student_id', $this->visible($user))->whereNull('cancelled_at')
            ->whereRaw('amount > discount + paid')
            ->whereRaw('date(due_on) in ('.implode(', ', array_fill(0, count($dues), '?')).')', array_keys($dues))
            ->orderBy('student_id')->orderBy('due_on')->orderBy('id')->get();
        $students = Student::query()->withTrashed()->whereIn('id', $charges->pluck('student_id')->unique()->all())->get()->keyBy('id');
        $places = $this->places($charges->pluck('student_id')->unique()->all());

        $result = [];

        foreach ($charges->groupBy('student_id') as $studentId => $list) {
            $items = array_values($list->map(fn (StudentCharge $c): array => ['charge' => $c, 'balance' => $c->balance(),
                'offset' => $dues[$c->due_on->toDateString()]])->all());
            $student = $students->get((int) $studentId) ?? throw new \LogicException('Student missing.');
            $result[] = ['student' => $student, 'place' => $places[(int) $studentId] ?? '', 'total' => array_sum(array_column($items, 'balance')),
                'items' => $items];
        }

        usort($result, fn (array $a, array $b): int => [$a['student']->last_name, $a['student']->first_name, $a['student']->id]
            <=> [$b['student']->last_name, $b['student']->first_name, $b['student']->id]);

        return $result;
    }

    /**
     * The school's reminder days, sorted (−7 = 7 days before the due day, 0 = on it, 7 = 7 days late).
     *
     * @return list<int>
     */
    public function schedule(): array
    {
        // Only whole days in the allowed range count, whatever was stored.
        $days = array_filter((array) $this->settings->get('fees.reminder_days'),
            fn (mixed $d): bool => is_int($d) && $d >= self::REMINDER_MIN && $d <= self::REMINDER_MAX);
        sort($days);

        return array_values(array_unique($days));
    }

    public function today(): string
    {
        return Carbon::now(School::query()->findOrFail($this->context->idOrFail())->timezone)->toDateString();
    }

    /**
     * @param  array{class?: int|null, section?: int|null, overdue_only?: bool, minimum?: int}  $filters
     * @return Builder<StudentCharge>
     */
    private function grouped(User $user, array $filters, string $today): Builder
    {
        // date(): SQLite keeps a time after the day; MySQL/MariaDB keep the day only.
        $balance = '(cast(amount as signed) - discount - paid)';
        $daysAgo = fn (int $days): string => Carbon::parse($today)->subDays($days)->toDateString();
        $ages = [];
        $bindings = [$today, $today];

        foreach (self::AGES as $i => $from) {
            $to = self::AGES[$i + 1] ?? null;
            $ages[] = 'sum(case when date(due_on) <= ?'.($to === null ? '' : ' and date(due_on) > ?')." then $balance else 0 end) as age".($i + 1);
            $bindings = [...$bindings, $daysAgo($from), ...($to === null ? [] : [$daysAgo($to)])];
        }

        $query = StudentCharge::query()->whereIn('student_id', $this->visible($user, $filters))->whereNull('cancelled_at')
            ->whereRaw('amount > discount + paid')
            ->selectRaw("student_id, sum($balance) as owed, sum(case when date(due_on) < ? then $balance else 0 end) as overdue,"
                .' min(case when date(due_on) < ? then date(due_on) end) as oldest_due, '.implode(', ', $ages), $bindings)
            ->groupBy('student_id');

        if (($filters['overdue_only'] ?? false) === true) {
            $query->havingRaw("sum(case when date(due_on) < ? then $balance else 0 end) > 0", [$today]);
        }

        if (($filters['minimum'] ?? 0) > 0) {
            $query->havingRaw("sum($balance) >= ?", [(int) $filters['minimum']]);
        }

        return $query;
    }

    /**
     * Ids of the students the person may see (and, when asked, in that class or section now).
     *
     * @param  array{class?: int|null, section?: int|null}  $filters
     * @return Builder<Student>
     */
    private function visible(?User $user, array $filters = []): Builder
    {
        // Students in the recycle bin are left out, like everywhere else.
        $query = ($user === null ? Student::query() : $this->scope->apply(Student::query(), $user))->select('students.id');
        $class = $filters['class'] ?? null;
        $section = $filters['section'] ?? null;

        if ($class !== null || $section !== null) {
            $year = AcademicYear::query()->where('is_current', true)->value('id');
            $placed = Enrollment::query()->where('academic_year_id', $year)->whereNull('ends_on')
                ->when($section !== null, fn ($q) => $q->where('section_id', $section))
                ->when($class !== null, fn ($q) => $q->whereHas('section', fn ($s) => $s->where('class_id', $class)))
                ->select('student_id');
            $query->whereIn('students.id', $placed);
        }

        return $query;
    }

    /**
     * Class and section now (current year), e.g. "Grade 1 A".
     *
     * @param  array<int>  $studentIds
     * @return array<int, string>
     */
    private function places(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $year = AcademicYear::query()->where('is_current', true)->value('id');
        $enrollments = Enrollment::query()->with('section.schoolClass')->where('academic_year_id', $year)->whereNull('ends_on')
            ->whereIn('student_id', $studentIds)->get();

        return $enrollments->mapWithKeys(fn (Enrollment $e): array => [$e->student_id => trim(($e->section?->schoolClass->name ?? '').' '.($e->section->name ?? ''))])->all();
    }

    private function day(mixed $value): ?string
    {
        return $value === null ? null : substr((string) $value, 0, 10);
    }
}
