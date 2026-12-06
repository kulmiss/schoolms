<?php

declare(strict_types=1);

namespace Modules\Fees\Http\Controllers;

use App\Activity\ActivityLog;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Money\Money;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Fees\Collection;
use Modules\Fees\Debtors;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Debtors list (with a CSV file) and fee reminders: who is due one on a day, and the school's schedule (D96, D113). */
final class DebtorController extends Controller
{
    public function __construct(
        private readonly Debtors $debtors,
        private readonly Collection $collection,
        private readonly SchoolSettings $settings,
        private readonly ActivityLog $activity,
        private readonly CurrentSchool $context,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $page = (int) ($request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']])['page'] ?? 1);
        $list = $this->debtors->list($this->currentUser($request), $filters, $page);
        $money = $this->money();

        return response()->json([
            'today' => $this->debtors->today(),
            'count' => $list['count'],
            'page' => $page,
            'per_page' => 50,
            'totals' => ['owed' => $money($list['totals']['owed']), 'overdue' => $money($list['totals']['overdue']),
                'ages' => array_map($money, $list['totals']['ages'])],
            'data' => array_map(fn (array $r): array => ['id' => $r['student']->ulid, 'name' => $r['student']->fullName(), 'number' => $r['student']->student_no,
                'status' => $r['student']->status, 'place' => $r['place'], 'owed' => $money($r['owed']), 'overdue' => $money($r['overdue']),
                'oldest_due' => $r['oldest_due'], 'ages' => array_map($money, $r['ages'])], $list['rows']),
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $list = $this->debtors->list($this->currentUser($request), $this->filters($request));
        $money = $this->money();
        $name = 'debtors-'.$this->debtors->today().'.csv';

        return response()->streamDownload(function () use ($list, $money): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\u{FEFF}");
            fputcsv($out, [__('Name'), __('Number'), __('Class'), __('Status'), __('Owed'), __('Overdue'), __('Oldest overdue fee'),
                __('1–30 days late'), __('31–60 days late'), __('61–90 days late'), __('More than 90 days late')], escape: '');

            foreach ($list['rows'] as $r) {
                fputcsv($out, [self::safe($r['student']->fullName()), self::safe($r['student']->student_no), self::safe($r['place']), $r['student']->status,
                    $money($r['owed']), $money($r['overdue']), $r['oldest_due'] ?? '', ...array_map($money, $r['ages'])], escape: '');
            }

            fputcsv($out, [__('Total'), '', '', '', $money($list['totals']['owed']), $money($list['totals']['overdue']), '',
                ...array_map($money, $list['totals']['ages'])], escape: '');
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Collected vs owed for a school year (default the current one), per class. */
    public function collection(Request $request): JsonResponse
    {
        $data = $request->validate(['year' => ['nullable', 'string', 'max:30']]);
        $year = isset($data['year']) ? AcademicYear::query()->where('ulid', $data['year'])->first() : AcademicYear::query()->where('is_current', true)->first();
        $year ?? abort(404);
        $report = $this->collection->forYear($this->currentUser($request), $year, $this->debtors->today());
        $money = $this->money();
        // Percent collected with one decimal, rounded half up, in integers only.
        $rate = function (int $collected, int $charged): ?string {
            if ($charged <= 0) {
                return null;
            }

            $tenths = intdiv($collected * 2000 + $charged, 2 * $charged);

            return intdiv($tenths, 10).'.'.($tenths % 10);
        };
        $present = fn (array $l): array => ['students' => $l['students'], 'charged' => $money($l['charged']), 'collected' => $money($l['collected']),
            'owed' => $money($l['owed']), 'overdue' => $money($l['overdue']), 'rate' => $rate($l['collected'], $l['charged'])];

        return response()->json([
            'year' => ['id' => $year->ulid, 'name' => $year->name],
            'years' => AcademicYear::query()->orderByDesc('starts_on')->get()->map(fn (AcademicYear $y): array => ['id' => $y->ulid, 'name' => $y->name,
                'current' => $y->is_current])->values()->all(),
            'classes' => array_map(fn (array $c): array => ['name' => $c['name']] + $present($c), $report['classes']),
            'totals' => $present($report['totals']),
        ]);
    }

    /** Fees due a reminder on a day (default today). Sending comes in Phase 6 (D96). */
    public function reminders(Request $request): JsonResponse
    {
        $data = $request->validate(['day' => ['nullable', 'date_format:Y-m-d']]);
        $day = (string) ($data['day'] ?? $this->debtors->today());
        $money = $this->money();

        return response()->json([
            'day' => $day,
            'schedule' => $this->debtors->schedule(),
            'data' => array_map(fn (array $r): array => ['id' => $r['student']->ulid, 'name' => $r['student']->fullName(), 'number' => $r['student']->student_no,
                'place' => $r['place'], 'total' => $money($r['total']),
                'items' => array_map(fn (array $i): array => ['description' => $i['charge']->description, 'due_on' => $i['charge']->due_on->toDateString(),
                    'balance' => $money($i['balance']), 'offset' => $i['offset']], $r['items'])], $this->debtors->reminders($this->currentUser($request), $day)),
        ]);
    }

    public function saveSchedule(Request $request): JsonResponse
    {
        $data = $request->validate(['days' => ['present', 'array', 'max:'.Debtors::REMINDER_COUNT],
            'days.*' => ['integer', 'min:'.Debtors::REMINDER_MIN, 'max:'.Debtors::REMINDER_MAX, 'distinct']]);
        $days = array_map(intval(...), (array) $data['days']);
        sort($days);

        if (count(array_unique($days)) !== count($days)) {
            throw ValidationException::withMessages(['days' => __('Each day only once.')]);
        }

        $before = $this->debtors->schedule();
        $this->settings->update(['fees.reminder_days' => $days]);
        $this->activity->record('fees.reminders_saved', ['type' => 'fee_plan', 'id' => null, 'label' => (string) __('Fee reminders')],
            ['days' => ['old' => implode(', ', $before), 'new' => implode(', ', $days)]]);

        return response()->json(['schedule' => $this->debtors->schedule()]);
    }

    /**
     * @return array{class?: int|null, section?: int|null, overdue_only?: bool, minimum?: int}
     */
    private function filters(Request $request): array
    {
        $data = $request->validate(['class' => ['nullable', 'string', 'max:30'], 'section' => ['nullable', 'string', 'max:30'],
            'overdue' => ['nullable', 'boolean'], 'minimum' => ['nullable', 'string', 'max:20']]);
        $minimum = isset($data['minimum']) && trim((string) $data['minimum']) !== ''
            ? (Money::parse((string) $data['minimum'], $this->school()->currency) ?? throw ValidationException::withMessages(['minimum' => __('Write an amount, like 500.00 (no commas).')]))
            : 0;

        return [
            'class' => isset($data['class']) ? (SchoolClass::query()->where('ulid', $data['class'])->value('id') ?? abort(404)) : null,
            'section' => isset($data['section']) ? (Section::query()->where('ulid', $data['section'])->value('id') ?? abort(404)) : null,
            'overdue_only' => (bool) ($data['overdue'] ?? false),
            'minimum' => $minimum,
        ];
    }

    /**
     * @return \Closure(int): string
     */
    private function money(): \Closure
    {
        $currency = $this->school()->currency;

        return fn (int $minor): string => Money::toDecimal($minor, $currency);
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }

    private static function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
