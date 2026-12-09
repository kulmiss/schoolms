<?php

declare(strict_types=1);

namespace Modules\Timetable\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Calendar\SchoolCalendar;
use Modules\Timetable\Models\Substitution;
use Modules\Timetable\Models\TimetableEntry;
use Modules\Timetable\StaffList;

/**
 * A teacher is absent on a date: each of their lessons gets a substitute, or does not take place.
 */
final class SubstitutionController extends Controller
{
    public function __construct(
        private readonly SchoolCalendar $calendar,
        private readonly StaffList $staff,
    ) {}

    /** All substitutions of one date. */
    public function index(Request $request): JsonResponse
    {
        $date = (string) $request->validate(['date' => ['required', 'date_format:Y-m-d']])['date'];

        return response()->json(['data' => Substitution::query()
            ->with(['entry.period', 'entry.section.schoolClass', 'entry.subject', 'entry.teacher.user', 'substitute.user'])
            ->where('on_date', $date)->get()
            ->filter(fn (Substitution $s): bool => $s->entry !== null)
            ->sortBy(fn (Substitution $s): string => (string) $s->entry?->period?->starts_at)
            ->map(fn (Substitution $s): array => $this->present($s))->values()->all()]);
    }

    /** The lessons of an absent teacher on a date, with who is free to take each one. */
    public function absence(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'teacher' => ['required', 'string']]);
        $date = (string) $data['date'];
        $teacher = Membership::query()->with('user')->where('ulid', $data['teacher'])->first() ?? abort(404);
        $closed = $this->closed($date);

        if ($closed !== null) {
            return response()->json(['date' => $date, 'closed' => $closed, 'lessons' => []]);
        }

        $year = AcademicYear::query()->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->first();
        $lessons = $year === null ? collect() : TimetableEntry::query()
            ->with(['period', 'section.schoolClass', 'subject', 'teacher.user'])
            ->where('academic_year_id', $year->id)->where('weekday', Carbon::parse($date)->dayOfWeek)->where('teacher_id', $teacher->id)
            ->get()->sortBy(fn (TimetableEntry $e): string => (string) $e->period?->starts_at)->values();
        $subs = Substitution::query()->with('substitute.user')->where('on_date', $date)->whereIn('timetable_entry_id', $lessons->pluck('id'))->get()->keyBy('timetable_entry_id');

        return response()->json([
            'date' => $date,
            'closed' => null,
            'teacher' => ['id' => $teacher->ulid, 'name' => $teacher->user?->name],
            'lessons' => $lessons->map(fn (TimetableEntry $e): array => TimetableController::presentEntry($e) + [
                'substitution' => $subs->has($e->id) ? $this->present($subs->get($e->id)) : null,
                'free' => $this->staff->freeAt($e, $date),
            ])->all(),
        ]);
    }

    /** Sets who takes a lesson on a date (substitute empty = the lesson does not take place). */
    public function upsert(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lesson' => ['required', 'string'],
            'date' => ['required', 'date_format:Y-m-d'],
            'substitute' => ['nullable', 'string'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $date = (string) $data['date'];
        $lesson = TimetableEntry::query()->with('section')->where('ulid', $data['lesson'])->first()
            ?? throw ValidationException::withMessages(['lesson' => __('Unknown lesson.')]);

        $closed = $this->closed($date);

        if ($closed !== null) {
            throw ValidationException::withMessages(['date' => __('There are no lessons on this day (:reason).', ['reason' => $closed])]);
        }

        $year = AcademicYear::query()->find($lesson->academic_year_id);

        if (Carbon::parse($date)->dayOfWeek !== $lesson->weekday || $year === null
            || $date < $year->starts_on->toDateString() || $date > $year->ends_on->toDateString()) {
            throw ValidationException::withMessages(['date' => __('This lesson is not on that date.')]);
        }

        $substitute = null;

        if (isset($data['substitute'])) {
            $substitute = Membership::query()->where('ulid', $data['substitute'])->first();

            if ($substitute === null || ! $this->staff->isFree($lesson, $date, $substitute)) {
                throw ValidationException::withMessages(['substitute' => __('This person is not free at that time.')]);
            }
        }

        $note = isset($data['note']) && trim((string) $data['note']) !== '' ? trim((string) $data['note']) : null;
        $sub = Substitution::query()->firstOrNew(['timetable_entry_id' => $lesson->id, 'on_date' => $date]);
        $sub->fill(['substitute_id' => $substitute?->id, 'note' => $note]);
        $sub->created_by ??= $this->currentUser($request)->id;
        $sub->save();

        return response()->json($this->present($sub->load(['entry.period', 'entry.section.schoolClass', 'entry.subject', 'entry.teacher.user', 'substitute.user'])));
    }

    public function destroy(Substitution $substitution): JsonResponse
    {
        $substitution->delete();

        return response()->json(['ok' => true]);
    }

    private function closed(string $date): ?string
    {
        if ($this->calendar->isWeekend($date)) {
            return (string) __('Weekend');
        }

        return $this->calendar->holidayOn($date)?->name;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(?Substitution $s): array
    {
        if ($s === null) {
            return [];
        }

        return [
            'id' => $s->ulid,
            'date' => $s->on_date->toDateString(),
            'lesson' => $s->entry === null ? null : TimetableController::presentEntry($s->entry),
            'substitute' => $s->substitute === null ? null : ['id' => $s->substitute->ulid, 'name' => $s->substitute->user?->name],
            'note' => $s->note,
        ];
    }
}
