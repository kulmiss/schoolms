<?php

declare(strict_types=1);

namespace Modules\Timetable\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Timetable\Models\BellSchedule;
use Modules\Timetable\Models\Period;
use Modules\Timetable\Models\TimetableEntry;

/**
 * Bell schedules: periods and breaks with their times, and which school days use them.
 */
final class BellController extends Controller
{
    private const TIME = 'regex:/^([01]\d|2[0-3]):[0-5]\d$/';

    public function __construct(private readonly CurrentSchool $context) {}

    public function index(): JsonResponse
    {
        $school = $this->context->get() ?? abort(403);

        return response()->json([
            'data' => BellSchedule::query()->with('periods')->orderBy('id')->get()->map($this->present(...))->values(),
            'weekend_days' => $school->weekend_days ?? [],
            'week_start' => $school->week_start,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatedSchedule($request, null);
        $schedule = BellSchedule::query()->create($data);

        return response()->json($this->present($schedule->load('periods')), 201);
    }

    public function update(Request $request, BellSchedule $schedule): JsonResponse
    {
        $data = $this->validatedSchedule($request, $schedule);
        $removed = array_values(array_diff($schedule->weekdays, $data['weekdays']));

        if ($removed !== [] && TimetableEntry::query()->whereIn('weekday', $removed)->whereIn('period_id', $schedule->periods()->select('id'))->exists()) {
            throw ValidationException::withMessages(['weekdays' => __('Lessons on a day you removed use this bell schedule. Move or delete them first.')]);
        }

        $schedule->update($data);

        return response()->json($this->present($schedule->load('periods')));
    }

    public function destroy(BellSchedule $schedule): JsonResponse
    {
        if (TimetableEntry::query()->whereIn('period_id', $schedule->periods()->select('id'))->exists()) {
            abort(409, __('Lessons use this bell schedule. Delete them first.'));
        }

        DB::transaction(function () use ($schedule): void {
            $schedule->periods()->get()->each->delete();
            $schedule->delete();
        });

        return response()->json(['ok' => true]);
    }

    public function storePeriod(Request $request, BellSchedule $schedule): JsonResponse
    {
        $period = Period::query()->create(['bell_schedule_id' => $schedule->id] + $this->validatedPeriod($request, $schedule, null));

        return response()->json($this->present($schedule->load('periods')) + ['period' => $period->ulid], 201);
    }

    public function updatePeriod(Request $request, Period $period): JsonResponse
    {
        $schedule = $period->schedule ?? abort(404);
        $data = $this->validatedPeriod($request, $schedule, $period);

        if ($data['is_break'] && ! $period->is_break && TimetableEntry::query()->where('period_id', $period->id)->exists()) {
            throw ValidationException::withMessages(['is_break' => __('Lessons use this period. Move them before making it a break.')]);
        }

        $period->update($data);

        return response()->json($this->present($schedule->load('periods')));
    }

    public function destroyPeriod(Period $period): JsonResponse
    {
        $count = TimetableEntry::query()->where('period_id', $period->id)->count();

        if ($count > 0) {
            abort(409, __(':count lessons use this period. Move or delete them first.', ['count' => (string) $count]));
        }

        $schedule = $period->schedule;
        $period->delete();

        return response()->json($schedule === null ? ['ok' => true] : $this->present($schedule->load('periods')));
    }

    /**
     * @return array{name: string, weekdays: list<int>}
     */
    private function validatedSchedule(Request $request, ?BellSchedule $schedule): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'weekdays' => ['required', 'array', 'min:1', 'max:7'],
            'weekdays.*' => ['integer', 'between:0,6', 'distinct'],
        ]);

        $school = $this->context->get() ?? abort(403);
        $weekdays = array_map(intval(...), $data['weekdays']);
        sort($weekdays);

        if (array_intersect($weekdays, $school->weekend_days ?? []) !== []) {
            throw ValidationException::withMessages(['weekdays' => __('A weekend day cannot have lessons. Change the weekend in the school settings first.')]);
        }

        $taken = BellSchedule::query()->when($schedule !== null, fn ($q) => $q->whereKeyNot($schedule?->id))->get()
            ->flatMap(fn (BellSchedule $s): array => $s->weekdays)->all();

        if (array_intersect($weekdays, $taken) !== []) {
            throw ValidationException::withMessages(['weekdays' => __('Another bell schedule already uses one of these days.')]);
        }

        return ['name' => trim((string) $data['name']), 'weekdays' => $weekdays];
    }

    /**
     * @return array{name: string, starts_at: string, ends_at: string, is_break: bool}
     */
    private function validatedPeriod(Request $request, BellSchedule $schedule, ?Period $period): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'starts_at' => ['required', 'string', self::TIME],
            'ends_at' => ['required', 'string', self::TIME],
            'is_break' => ['nullable', 'boolean'],
        ]);

        if ($data['ends_at'] <= $data['starts_at']) {
            throw ValidationException::withMessages(['ends_at' => __('The end must be after the start.')]);
        }

        $overlap = Period::query()->where('bell_schedule_id', $schedule->id)
            ->when($period !== null, fn ($q) => $q->whereKeyNot($period?->id))
            ->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])->first();

        if ($overlap !== null) {
            throw ValidationException::withMessages(['starts_at' => __('This time overlaps :name.', ['name' => $overlap->name])]);
        }

        return [
            'name' => trim((string) $data['name']),
            'starts_at' => (string) $data['starts_at'],
            'ends_at' => (string) $data['ends_at'],
            'is_break' => (bool) ($data['is_break'] ?? false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(BellSchedule $schedule): array
    {
        return [
            'id' => $schedule->ulid,
            'name' => $schedule->name,
            'weekdays' => $schedule->weekdays,
            'periods' => $schedule->periods->map(fn (Period $p): array => [
                'id' => $p->ulid,
                'name' => $p->name,
                'starts_at' => $p->starts_at,
                'ends_at' => $p->ends_at,
                'is_break' => $p->is_break,
            ])->values()->all(),
        ];
    }
}
