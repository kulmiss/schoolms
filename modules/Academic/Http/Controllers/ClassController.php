<?php

declare(strict_types=1);

namespace Modules\Academic\Http\Controllers;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Membership;
use App\Settings\SchoolSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Names;

/**
 * Classes (grades), their sections and the subjects taught in them.
 */
final class ClassController extends Controller
{
    public function __construct(
        private readonly Access $access,
        private readonly SchoolSettings $settings,
        private readonly ActivityLog $activity,
    ) {}

    public function index(): JsonResponse
    {
        $classes = SchoolClass::query()
            ->with(['sections.branch', 'sections.classTeacher.user', 'classSubjects.subject'])
            ->orderBy('sort')->orderBy('name')
            ->get();

        return response()->json(['data' => $classes->map($this->present(...))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        $class = DB::transaction(function () use ($data): SchoolClass {
            $class = SchoolClass::query()->create($data);
            // Every class has at least one section, so students always have a place.
            Section::query()->create(['class_id' => $class->id, 'name' => 'A']);

            return $class;
        });

        return response()->json($this->present($this->fresh($class)), 201);
    }

    public function update(Request $request, SchoolClass $class): JsonResponse
    {
        $class->update($this->validated($request, $class));

        return response()->json($this->present($this->fresh($class)));
    }

    public function destroy(SchoolClass $class): JsonResponse
    {
        $class->delete();

        return response()->json(['ok' => true]);
    }

    /** Replaces the subjects of a class (one call = one log row). */
    public function setSubjects(Request $request, SchoolClass $class): JsonResponse
    {
        $data = $request->validate([
            'subjects' => ['present', 'array', 'max:40'],
            'subjects.*.subject' => ['required', 'string', 'distinct'],
            'subjects.*.is_elective' => ['required', 'boolean'],
            'subjects.*.periods_per_week' => ['nullable', 'integer', 'min:0', 'max:20'],
        ]);

        $rows = [];

        foreach ($data['subjects'] as $i => $item) {
            $subject = Subject::query()->where('ulid', $item['subject'])->first();

            if ($subject === null) {
                throw ValidationException::withMessages(["subjects.$i.subject" => __('Unknown subject.')]);
            }

            $rows[$subject->id] = [
                'subject' => $subject,
                'is_elective' => (bool) $item['is_elective'],
                'periods_per_week' => isset($item['periods_per_week']) ? (int) $item['periods_per_week'] : null,
            ];
        }

        DB::transaction(function () use ($class, $rows): void {
            $before = $this->describeSubjects($class);
            ClassSubject::query()->where('class_id', $class->id)->whereNotIn('subject_id', array_keys($rows))->delete();

            foreach ($rows as $subjectId => $row) {
                ClassSubject::query()->updateOrCreate(
                    ['class_id' => $class->id, 'subject_id' => $subjectId],
                    ['is_elective' => $row['is_elective'], 'periods_per_week' => $row['periods_per_week']],
                );
            }

            $after = $this->describeSubjects($class);

            if ($before !== $after) {
                $this->activity->record('class.subjects_changed', ['type' => 'class', 'id' => $class->ulid, 'label' => $class->name], [
                    'subjects' => ['old' => $before, 'new' => $after],
                ]);
            }
        });

        return response()->json($this->present($this->fresh($class)));
    }

    public function storeSection(Request $request, SchoolClass $class): JsonResponse
    {
        $section = Section::query()->create(['class_id' => $class->id] + $this->validatedSection($request, $class));

        return response()->json($this->presentSection($section->load(['branch', 'classTeacher.user'])), 201);
    }

    public function updateSection(Request $request, Section $section): JsonResponse
    {
        $class = $this->classOf($section);
        $section->update($this->validatedSection($request, $class, $section));

        return response()->json($this->presentSection($section->refresh()->load(['branch', 'classTeacher.user'])));
    }

    public function destroySection(Section $section): JsonResponse
    {
        $class = $this->classOf($section);

        if (Section::query()->where('class_id', $class->id)->count() <= 1) {
            abort(409, __('A class needs at least one section.'));
        }

        $section->delete();

        return response()->json(['ok' => true]);
    }

    private function classOf(Section $section): SchoolClass
    {
        $class = $section->schoolClass;

        if ($class === null || $class->trashed()) {
            abort(404);
        }

        return $class;
    }

    /**
     * @return array{name: string, level: string, sort: int}
     */
    private function validated(Request $request, ?SchoolClass $class = null): array
    {
        $levels = $this->settings->get('school.levels');
        $allowed = is_array($levels) && $levels !== [] ? $levels : SchoolSettings::LEVELS;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'level' => ['required', 'string', Rule::in($allowed)],
            'sort' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        if (Names::classTaken($data['name'], $class?->id)) {
            throw ValidationException::withMessages(['name' => __('Another class already has this name.')]);
        }

        return ['name' => trim($data['name']), 'level' => $data['level'], 'sort' => (int) ($data['sort'] ?? ($class === null ? 0 : $class->sort))];
    }

    /**
     * @return array{name: string, branch_id: int|null, capacity: int|null, class_teacher_id: int|null}
     */
    private function validatedSection(Request $request, SchoolClass $class, ?Section $section = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:20'],
            'branch' => ['nullable', 'string'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'class_teacher' => ['nullable', 'string'],
        ]);

        $branchId = null;

        if (isset($data['branch'])) {
            $branchId = Branch::query()->where('ulid', $data['branch'])->value('id')
                ?? throw ValidationException::withMessages(['branch' => __('Unknown branch.')]);
            $branchId = (int) $branchId;
        }

        $teacherId = null;

        if (isset($data['class_teacher'])) {
            $membership = Membership::query()->with('user')->where('ulid', $data['class_teacher'])
                ->where('status', Membership::STATUS_ACTIVE)->first();

            if ($membership === null || $membership->user === null || ! $this->access->isStaff($membership->user)) {
                throw ValidationException::withMessages(['class_teacher' => __('Choose a staff member of this school.')]);
            }

            $teacherId = $membership->id;
        }

        if (Names::sectionTaken($class->id, $branchId, $data['name'], $section?->id)) {
            throw ValidationException::withMessages(['name' => __('This class already has a section with this name.')]);
        }

        return [
            'name' => trim($data['name']),
            'branch_id' => $branchId,
            'capacity' => isset($data['capacity']) ? (int) $data['capacity'] : null,
            'class_teacher_id' => $teacherId,
        ];
    }

    /**
     * @return list<string> "Maths (elective, 4/week)" style, sorted
     */
    private function describeSubjects(SchoolClass $class): array
    {
        $out = ClassSubject::query()->with('subject')->where('class_id', $class->id)->get()
            ->filter(fn (ClassSubject $cs): bool => $cs->subject !== null)
            ->map(fn (ClassSubject $cs): string => $cs->subject?->code.($cs->is_elective ? ' (elective)' : '').($cs->periods_per_week !== null ? ' '.$cs->periods_per_week.'/week' : ''))
            ->all();
        sort($out);

        return $out;
    }

    private function fresh(SchoolClass $class): SchoolClass
    {
        return $class->refresh()->load(['sections.branch', 'sections.classTeacher.user', 'classSubjects.subject']);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(SchoolClass $class): array
    {
        return [
            'id' => $class->ulid,
            'name' => $class->name,
            'level' => $class->level,
            'sort' => $class->sort,
            'sections' => $class->sections->map($this->presentSection(...))->values(),
            'subjects' => $class->classSubjects
                ->filter(fn (ClassSubject $cs): bool => $cs->subject !== null)
                ->sortBy(fn (ClassSubject $cs): string => (string) $cs->subject?->name)
                ->map(fn (ClassSubject $cs): array => [
                    'subject' => $cs->subject?->ulid,
                    'name' => $cs->subject?->name,
                    'code' => $cs->subject?->code,
                    'is_elective' => $cs->is_elective,
                    'periods_per_week' => $cs->periods_per_week,
                ])->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentSection(Section $section): array
    {
        return [
            'id' => $section->ulid,
            'name' => $section->name,
            'branch' => $section->branch === null ? null : ['id' => $section->branch->ulid, 'name' => $section->branch->name],
            'capacity' => $section->capacity,
            'class_teacher' => $section->classTeacher?->user === null ? null : [
                'id' => $section->classTeacher->ulid,
                'name' => $section->classTeacher->user->name,
            ],
        ];
    }
}
