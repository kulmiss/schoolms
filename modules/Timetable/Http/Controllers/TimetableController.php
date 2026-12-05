<?php

declare(strict_types=1);

namespace Modules\Timetable\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Tenancy\CurrentSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Calendar\SchoolCalendar;
use Modules\Timetable\Clashes;
use Modules\Timetable\Models\BellSchedule;
use Modules\Timetable\Models\Period;
use Modules\Timetable\Models\Substitution;
use Modules\Timetable\Models\TimetableEntry;
use Modules\Timetable\StaffList;

/**
 * Weekly timetables (per section, per teacher), lessons, and the lessons of one date.
 */
final class TimetableController extends Controller
{
    public function __construct(
        private readonly Clashes $clashes,
        private readonly CurrentSchool $context,
        private readonly Access $access,
        private readonly SchoolCalendar $calendar,
        private readonly StaffList $staff,
    ) {}

    /** The week of one section, with what is planned per subject. */
    public function section(Request $request, Section $section): JsonResponse
    {
        $year = $this->year($request);
        $entries = $this->entries($year)->where('section_id', $section->id)->get();
        $plan = ClassSubject::query()->with('subject')->where('class_id', $section->class_id)->get();
        $counts = $entries->countBy('subject_id');

        return response()->json($this->week($year) + [
            'section' => ['id' => $section->ulid, 'name' => $section->loadMissing('schoolClass')->label()],
            'entries' => $this->presentEntries($entries, $plan),
            'subjects' => $plan->filter(fn (ClassSubject $cs): bool => $cs->subject !== null)
                ->sortBy(fn (ClassSubject $cs): string => (string) $cs->subject?->name)
                ->map(fn (ClassSubject $cs): array => [
                    'id' => (string) $cs->subject?->ulid,
                    'name' => (string) $cs->subject?->name,
                    'is_elective' => $cs->is_elective,
                    'per_week' => $cs->periods_per_week,
                    'planned' => (int) ($counts[$cs->subject_id] ?? 0),
                ])->values()->all(),
            'teachers' => $this->access->can($this->currentUser($request), 'timetable.manage')
                ? $this->staff->forSection($section)
                : [],
        ]);
    }

    /** Everyone who can teach (to choose a teacher's week or an absent teacher). */
    public function teachers(): JsonResponse
    {
        return response()->json(['data' => $this->staff->everyone()]);
    }

    /** The week of one teacher ("me" = the person asking). */
    public function teacher(Request $request, string $teacher): JsonResponse
    {
        $year = $this->year($request);
        $membership = $this->teacherOf($request, $teacher);
        $entries = $this->entries($year)->where('teacher_id', $membership->id)->get();

        return response()->json($this->week($year) + [
            'teacher' => ['id' => $membership->ulid, 'name' => $membership->user?->name],
            'entries' => $this->presentEntries($entries, null),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $year = $this->year($request);
        $data = $request->validate(['section' => ['required', 'string']]);
        $section = Section::query()->with('schoolClass')->where('ulid', $data['section'])->first()
            ?? throw ValidationException::withMessages(['section' => __('Unknown section.')]);
        [$weekday, $period, $subject, $teacher] = $this->validatedLesson($request);

        $result = $this->clashes->check($year->id, $section, $weekday, $period, $subject->id, $teacher);
        $this->refuse($result['errors']);

        $entry = TimetableEntry::query()->create([
            'academic_year_id' => $year->id,
            'section_id' => $section->id,
            'weekday' => $weekday,
            'period_id' => $period->id,
            'subject_id' => $subject->id,
            'teacher_id' => $teacher?->id,
        ]);

        return response()->json(['id' => $entry->ulid, 'warnings' => $result['warnings']], 201);
    }

    public function update(Request $request, TimetableEntry $entry): JsonResponse
    {
        $section = $entry->section ?? abort(404);
        [$weekday, $period, $subject, $teacher] = $this->validatedLesson($request);

        $result = $this->clashes->check($entry->academic_year_id, $section, $weekday, $period, $subject->id, $teacher, $entry->id);
        $this->refuse($result['errors']);

        // Substitutions belong to the old day and time: they no longer fit after a move.
        if ($entry->weekday !== $weekday || $entry->period_id !== $period->id) {
            Substitution::query()->where('timetable_entry_id', $entry->id)->get()->each->delete();
        }

        $entry->update(['weekday' => $weekday, 'period_id' => $period->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher?->id]);

        return response()->json(['id' => $entry->ulid, 'warnings' => $result['warnings']]);
    }

    public function destroy(TimetableEntry $entry): JsonResponse
    {
        $entry->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * The lessons of one date for a teacher or a section, with substitutions.
     * Holidays and weekends have no lessons.
     */
    public function day(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'teacher' => ['nullable', 'string', 'required_without:section'],
            'section' => ['nullable', 'string'],
        ]);
        $date = (string) $data['date'];

        if ($this->calendar->isWeekend($date)) {
            return response()->json(['date' => $date, 'closed' => (string) __('Weekend'), 'lessons' => []]);
        }

        $holiday = $this->calendar->holidayOn($date);

        if ($holiday !== null) {
            return response()->json(['date' => $date, 'closed' => $holiday->name, 'lessons' => []]);
        }

        $year = AcademicYear::query()->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->first();

        if ($year === null) {
            return response()->json(['date' => $date, 'closed' => (string) __('Not in a school year'), 'lessons' => []]);
        }

        $weekday = Carbon::parse($date)->dayOfWeek;
        $subs = Substitution::query()->with('substitute.user')->where('on_date', $date)->get()->keyBy('timetable_entry_id');

        if (isset($data['teacher'])) {
            $teacher = $this->teacherOf($request, (string) $data['teacher']);
            $own = $this->entries($year)->where('weekday', $weekday)->where('teacher_id', $teacher->id)->get();
            $covering = $this->entries($year)->whereIn('id', $subs->filter(fn (Substitution $s): bool => $s->substitute_id === $teacher->id)->keys())->get();
            $lessons = $own->merge($covering);
        } else {
            $section = Section::query()->where('ulid', (string) $data['section'])->first() ?? abort(404);
            $lessons = $this->entries($year)->where('weekday', $weekday)->where('section_id', $section->id)->get();
        }

        return response()->json([
            'date' => $date,
            'closed' => null,
            'lessons' => $lessons->sortBy(fn (TimetableEntry $e): string => (string) $e->period?->starts_at)->values()
                ->map(function (TimetableEntry $e) use ($subs): array {
                    $sub = $subs->get($e->id);

                    return self::presentEntry($e) + [
                        'substitution' => $sub === null ? null : [
                            'id' => $sub->ulid,
                            'substitute' => $sub->substitute === null ? null : ['id' => $sub->substitute->ulid, 'name' => $sub->substitute->user?->name],
                            'note' => $sub->note,
                        ],
                    ];
                })->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function presentEntry(TimetableEntry $e): array
    {
        return [
            'id' => $e->ulid,
            'weekday' => $e->weekday,
            'period' => ['id' => (string) $e->period?->ulid, 'name' => (string) $e->period?->name, 'starts_at' => (string) $e->period?->starts_at, 'ends_at' => (string) $e->period?->ends_at],
            'section' => ['id' => (string) $e->section?->ulid, 'name' => (string) $e->section?->label()],
            'subject' => ['id' => (string) $e->subject?->ulid, 'name' => (string) $e->subject?->name, 'code' => $e->subject?->code],
            'teacher' => $e->teacher === null ? null : ['id' => $e->teacher->ulid, 'name' => $e->teacher->user?->name],
        ];
    }

    /**
     * @return Builder<TimetableEntry>
     */
    private function entries(AcademicYear $year): Builder
    {
        return TimetableEntry::query()->with(['period', 'section.schoolClass', 'subject', 'teacher.user'])->where('academic_year_id', $year->id);
    }

    /**
     * Days and bell schedules, in the school's week order (week start first).
     *
     * @return array<string, mixed>
     */
    private function week(AcademicYear $year): array
    {
        $school = $this->context->get() ?? abort(403);
        $schedules = BellSchedule::query()->with('periods')->orderBy('id')->get();
        $days = [];

        for ($i = 0; $i < 7; $i++) {
            $weekday = ($school->week_start + $i) % 7;

            if (in_array($weekday, $school->weekend_days ?? [], true)) {
                continue;
            }

            $schedule = $schedules->first(fn (BellSchedule $s): bool => in_array($weekday, $s->weekdays, true));

            if ($schedule !== null) {
                $days[] = ['weekday' => $weekday, 'schedule' => $schedule->ulid];
            }
        }

        return [
            'year' => ['id' => $year->ulid, 'name' => $year->name],
            'days' => $days,
            'schedules' => $schedules->map(fn (BellSchedule $s): array => [
                'id' => $s->ulid,
                'name' => $s->name,
                'periods' => $s->periods->map(fn (Period $p): array => [
                    'id' => $p->ulid, 'name' => $p->name, 'starts_at' => $p->starts_at, 'ends_at' => $p->ends_at, 'is_break' => $p->is_break,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, TimetableEntry>  $entries
     * @param  Collection<int, ClassSubject>|null  $plan  the class plan (section view) for "too many" warnings
     * @return list<array<string, mixed>>
     */
    private function presentEntries(Collection $entries, ?Collection $plan): array
    {
        $counts = $entries->countBy('subject_id');
        $assigned = TeacherAssignment::query()->whereIn('membership_id', $entries->pluck('teacher_id')->filter()->unique())->get();

        return array_values($entries->map(function (TimetableEntry $e) use ($plan, $counts, $assigned): array {
            $warnings = [];
            $section = $e->section;

            if ($e->teacher !== null && $section !== null && $section->class_teacher_id !== $e->teacher_id
                && ! $assigned->contains(fn (TeacherAssignment $a): bool => $a->membership_id === $e->teacher_id && $a->section_id === $e->section_id
                    && ($a->subject_id === null || $a->subject_id === $e->subject_id))) {
                $warnings[] = (string) __(':name is not assigned to teach this class.', ['name' => (string) $e->teacher->user?->name]);
            }

            $perWeek = $plan?->firstWhere('subject_id', $e->subject_id)?->periods_per_week;

            if ($perWeek !== null && $perWeek > 0 && ($counts[$e->subject_id] ?? 0) > $perWeek) {
                $warnings[] = (string) __('More lessons a week than the class plan (:plan).', ['plan' => (string) $perWeek]);
            }

            return self::presentEntry($e) + ['warnings' => $warnings];
        })->values()->all());
    }

    /**
     * @return array{0: int, 1: Period, 2: Subject, 3: Membership|null}
     */
    private function validatedLesson(Request $request): array
    {
        $data = $request->validate([
            'weekday' => ['required', 'integer', 'between:0,6'],
            'period' => ['required', 'string'],
            'subject' => ['required', 'string'],
            'teacher' => ['nullable', 'string'],
        ]);

        $period = Period::query()->where('ulid', $data['period'])->first() ?? throw ValidationException::withMessages(['period' => __('Unknown period.')]);
        $subject = Subject::query()->where('ulid', $data['subject'])->first() ?? throw ValidationException::withMessages(['subject' => __('Unknown subject.')]);
        $teacher = isset($data['teacher'])
            ? (Membership::query()->with('user')->where('ulid', $data['teacher'])->first() ?? throw ValidationException::withMessages(['teacher' => __('Choose a staff member of this school.')]))
            : null;

        return [(int) $data['weekday'], $period, $subject, $teacher];
    }

    /**
     * @param  array<string, string>  $errors
     */
    private function refuse(array $errors): void
    {
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** The year asked for (?year=…), or the current one. */
    private function year(Request $request): AcademicYear
    {
        $ulid = $request->query('year');

        $year = is_string($ulid) && $ulid !== ''
            ? AcademicYear::query()->where('ulid', $ulid)->first()
            : AcademicYear::query()->where('is_current', true)->first();

        return $year ?? throw ValidationException::withMessages(['year' => __('Add a school year first.')]);
    }

    private function teacherOf(Request $request, string $teacher): Membership
    {
        $user = $this->currentUser($request);
        $membership = $teacher === 'me'
            ? $this->access->membership($user)
            : Membership::query()->where('ulid', $teacher)->first();

        if ($membership === null) {
            abort(404);
        }

        return $membership->loadMissing('user');
    }
}
