<?php

declare(strict_types=1);

namespace Modules\Timetable\Http\Controllers;

use App\Activity\ActivityLog;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Timetable\Generator;
use Modules\Timetable\Models\Period;
use Modules\Timetable\Models\SubjectRule;
use Modules\Timetable\Models\TeacherUnavailability;
use Modules\Timetable\Models\TimetableEntry;
use Modules\Timetable\Models\TimetableSetting;

/**
 * Rules for timetables (teacher limits, times teachers cannot teach, double lessons)
 * and the automatic generator (D68).
 */
final class GeneratorController extends Controller
{
    public function __construct(
        private readonly Generator $generator,
        private readonly ActivityLog $activity,
    ) {}

    public function rules(): JsonResponse
    {
        $setting = TimetableSetting::query()->first();

        return response()->json([
            'teacher_max_per_day' => $setting->teacher_max_per_day ?? 6,
            'teacher_max_per_week' => $setting->teacher_max_per_week ?? 30,
            'unavailable' => TeacherUnavailability::query()->with(['membership.user'])->get()
                ->groupBy('membership_id')
                ->map(fn ($rows): array => [
                    'teacher' => ['id' => (string) $rows->first()?->membership?->ulid, 'name' => $rows->first()?->membership?->user?->name],
                    'times' => $rows->map(fn (TeacherUnavailability $u): array => [
                        'weekday' => $u->weekday,
                        'period' => $u->period_id === null ? null : Period::query()->whereKey($u->period_id)->value('ulid'),
                    ])->values()->all(),
                ])->values()->all(),
            'doubles' => SubjectRule::query()->where('doubles', '>', 0)->get()->map(fn (SubjectRule $r): array => [
                'class' => SchoolClass::query()->whereKey($r->class_id)->value('ulid'),
                'subject' => Subject::query()->whereKey($r->subject_id)->value('ulid'),
                'doubles' => $r->doubles,
            ])->values()->all(),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'teacher_max_per_day' => ['required', 'integer', 'min:1', 'max:20'],
            'teacher_max_per_week' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        TimetableSetting::query()->updateOrCreate([], $data);

        return $this->rules();
    }

    public function updateTeacher(Request $request, Membership $membership): JsonResponse
    {
        $request->validate([
            'unavailable' => ['present', 'array', 'max:100'],
            'unavailable.*.weekday' => ['required', 'integer', 'between:0,6'],
            'unavailable.*.period' => ['nullable', 'string'],
        ]);

        $rows = [];

        foreach ((array) $request->input('unavailable', []) as $i => $item) {
            $periodUlid = data_get($item, 'period');
            $period = $periodUlid === null ? null : Period::query()->where('ulid', (string) $periodUlid)->first();

            if ($periodUlid !== null && $period === null) {
                throw ValidationException::withMessages(["unavailable.$i.period" => __('Unknown period.')]);
            }

            $rows[(int) data_get($item, 'weekday').':'.($period->id ?? 0)] = ['weekday' => (int) data_get($item, 'weekday'), 'period_id' => $period?->id];
        }

        DB::transaction(function () use ($membership, $rows): void {
            TeacherUnavailability::query()->where('membership_id', $membership->id)->get()->each->delete();

            foreach ($rows as $row) {
                TeacherUnavailability::query()->create(['membership_id' => $membership->id] + $row);
            }
        });

        return $this->rules();
    }

    public function updateClass(Request $request, SchoolClass $class): JsonResponse
    {
        $request->validate([
            'doubles' => ['present', 'array', 'max:40'],
            'doubles.*.subject' => ['required', 'string', 'distinct'],
            'doubles.*.doubles' => ['required', 'integer', 'min:0', 'max:5'],
        ]);

        DB::transaction(function () use ($request, $class): void {
            foreach ((array) $request->input('doubles', []) as $i => $item) {
                $subject = Subject::query()->where('ulid', (string) data_get($item, 'subject'))->first()
                    ?? throw ValidationException::withMessages(["doubles.$i.subject" => __('This class does not have this subject.')]);
                $plan = ClassSubject::query()->where('class_id', $class->id)->where('subject_id', $subject->id)->first()
                    ?? throw ValidationException::withMessages(["doubles.$i.subject" => __('This class does not have this subject.')]);

                $doubles = (int) data_get($item, 'doubles');

                if ($doubles * 2 > (int) $plan->periods_per_week) {
                    throw ValidationException::withMessages(["doubles.$i.doubles" => __('More double lessons than lessons a week.')]);
                }

                SubjectRule::query()->updateOrCreate(['class_id' => $class->id, 'subject_id' => $subject->id], ['doubles' => $doubles]);
            }
        });

        return $this->rules();
    }

    /**
     * Builds timetables. With apply=false it only shows what would happen (nothing is saved).
     * The same seed gives the same result, so a preview can be applied exactly.
     */
    public function generate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sections' => ['nullable', 'array', 'max:500'],
            'sections.*' => ['string'],
            'keep_existing' => ['required', 'boolean'],
            'apply' => ['required', 'boolean'],
            'seed' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
        ]);

        $year = AcademicYear::query()->where('is_current', true)->first() ?? throw ValidationException::withMessages(['year' => __('Add a school year first.')]);
        $sections = array_values(Section::query()->with('schoolClass')
            ->when(isset($data['sections']), fn ($q) => $q->whereIn('ulid', $data['sections']))
            ->orderBy('class_id')->orderBy('name')->get()->all());

        if ($sections === []) {
            throw ValidationException::withMessages(['sections' => __('Choose at least one section.')]);
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        $keep = (bool) $data['keep_existing'];
        $seed = (int) ($data['seed'] ?? random_int(1, 1_000_000));
        $result = $this->generator->build($year, $sections, $keep, $seed);

        if ($data['apply']) {
            DB::transaction(function () use ($year, $sections, $keep, $result): void {
                $ids = array_map(fn (Section $s): int => $s->id, $sections);

                $this->activity->quietly(function () use ($year, $ids, $keep, $result): void {
                    if (! $keep) {
                        TimetableEntry::query()->where('academic_year_id', $year->id)->whereIn('section_id', $ids)->get()->each->delete();
                    }

                    foreach ($result['entries'] as $entry) {
                        TimetableEntry::query()->create(['academic_year_id' => $year->id] + $entry);
                    }
                });

                // One log row for the whole run (not one per lesson).
                $this->activity->record('timetable.generated', ['type' => 'timetable', 'id' => $year->ulid, 'label' => $year->name], [
                    'sections' => ['new' => count($ids)],
                    'lessons' => ['new' => $result['placed']],
                    'replaced' => ['new' => $result['replaced']],
                ]);
            });
        }

        return response()->json([
            'seed' => $seed,
            'applied' => (bool) $data['apply'],
            'sections' => count($sections),
            'placed' => $result['placed'],
            'wanted' => $result['wanted'],
            'replaced' => $result['replaced'],
            'missing' => $result['missing'],
            'no_teacher' => count(array_filter($result['entries'], fn (array $e): bool => $e['teacher_id'] === null)),
        ]);
    }
}
