<?php

declare(strict_types=1);

namespace Modules\Students\Http\Controllers;

use App\Access\FieldAccess;
use App\Activity\ActivityLog;
use App\Http\Controllers\Controller;
use App\Models\StoredFile;
use App\Models\User;
use App\Support\Sequences;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Section;
use Modules\Students\Enrollments;
use Modules\Students\FieldGuard;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Family;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentDocument;
use Modules\Students\Models\StudentGuardian;
use Modules\Students\Models\StudentMedical;
use Modules\Students\Models\StudentSubject;
use Modules\Students\StudentLimit;
use Modules\Students\StudentNumbers;
use Modules\Students\StudentScope;

final class StudentController extends Controller
{
    private const PAGE = 50;

    public function __construct(
        private readonly FieldGuard $fields,
        private readonly Enrollments $enrollments,
        private readonly StudentNumbers $numbers,
        private readonly ActivityLog $activity,
        private readonly CurrentSchool $context,
        private readonly StudentLimit $limit,
        private readonly StudentScope $scope,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in([...Student::STATUSES, 'all'])],
            'class' => ['nullable', 'string'],
            'section' => ['nullable', 'string'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $year = Enrollments::currentYear();
        $search = trim((string) ($data['search'] ?? ''));
        $like = addcslashes($search, '%_\\').'%';
        $status = $data['status'] ?? 'active';

        $sectionIds = null;

        if (isset($data['section'])) {
            $sectionIds = Section::query()->where('ulid', $data['section'])->pluck('id')->all();
        } elseif (isset($data['class'])) {
            $sectionIds = Section::query()->whereHas('schoolClass', fn ($q) => $q->where('ulid', $data['class']))->pluck('id')->all();
        }

        $user = $this->currentUser($request);
        $page = $this->scope->apply(Student::query(), $user)
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)
                ->orWhere('middle_name', 'like', $like)
                ->orWhere('student_no', 'like', $like)))
            ->when($sectionIds !== null, fn ($q) => $q->whereHas('enrollments', fn ($e) => $e
                ->whereIn('section_id', $sectionIds)->whereNull('ends_on')
                ->when($year !== null, fn ($y) => $y->where('academic_year_id', $year === null ? 0 : $year->id))))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate(self::PAGE);

        $ids = array_values(array_map(intval(...), $page->getCollection()->pluck('id')->all()));
        $current = $this->currentSections($ids, $year);

        // The medical alert sign: for people who may see medical notes, and for class teachers (their own class only).
        $seesMedical = $this->fields->level($user, 'students.medical')->canView();
        $classTeacherOf = $this->scope->classTeacherSectionIds($user);
        $alerts = $seesMedical || $classTeacherOf !== []
            ? array_flip(array_map(intval(...), StudentMedical::query()->whereIn('student_id', $ids)->where('has_alert', true)->pluck('student_id')->all()))
            : [];
        $openSections = $classTeacherOf === [] || $seesMedical || $year === null ? [] : Enrollment::query()
            ->whereIn('student_id', $ids)->where('academic_year_id', $year->id)->whereNull('ends_on')
            ->pluck('section_id', 'student_id')->all();

        return response()->json([
            'data' => $page->getCollection()->map(fn (Student $s): array => [
                'id' => $s->ulid,
                'student_no' => $s->student_no,
                'name' => $s->fullName(),
                'gender' => $s->gender,
                'status' => $s->status,
                'section' => $current[$s->id] ?? null,
                'medical_alert' => isset($alerts[$s->id]) && ($seesMedical || in_array((int) ($openSections[$s->id] ?? 0), $classTeacherOf, true)),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** What the student forms need: number mode, sections, and which protected fields may be filled. */
    public function formOptions(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $year = Enrollments::currentYear();
        $sections = Section::query()->with(['schoolClass', 'branch'])->get()
            ->filter(fn (Section $s): bool => $s->schoolClass !== null && ! $s->schoolClass->trashed())
            ->sortBy([fn (Section $s): int => (int) $s->schoolClass?->sort, fn (Section $s): string => Enrollments::sectionLabel($s)])
            ->map(fn (Section $s): array => [
                'id' => $s->ulid,
                'name' => Enrollments::sectionLabel($s),
                'branch' => $s->branch?->name,
            ])->values();

        return response()->json([
            'id_mode' => $this->numbers->isManual() ? 'manual' : 'auto',
            'current_year' => $year === null ? null : ['id' => $year->ulid, 'name' => $year->name],
            'sections' => $sections,
            'can' => [
                'edit_contact' => $this->fields->level($user, 'students.contact') === FieldAccess::Edit,
                'edit_identity' => $this->fields->level($user, 'students.identity') === FieldAccess::Edit,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $this->validated($request, $user);
        $place = $request->validate([
            'section' => ['nullable', 'string'],
            'allow_duplicate' => ['nullable', 'boolean'],
        ]);

        if (! $request->boolean('allow_duplicate')) {
            $twins = $this->possibleDuplicates($data);

            if ($twins !== []) {
                return response()->json([
                    'message' => __('A student with the same name and birth date already exists.'),
                    'code' => 'possible_duplicate',
                    'matches' => $twins,
                ], 409);
            }
        }

        $section = isset($place['section']) ? $this->section($place['section']) : null;
        $year = Enrollments::currentYear();

        if ($section !== null && $year === null) {
            throw ValidationException::withMessages(['section' => __('Add a school year first.')]);
        }

        $student = DB::transaction(function () use ($data, $section, $year): Student {
            $this->limit->assertRoomForOne();

            if (! $this->numbers->isManual() || ($data['student_no'] ?? '') === '') {
                $data['student_no'] = $this->numbers->next(Carbon::parse($data['admitted_on']));
            }

            $student = Student::query()->create($data + ['status' => 'active']);

            if ($section !== null) {
                // $year is set: checked above.
                $start = max($data['admitted_on'], $year->starts_on->toDateString());
                $this->enrollments->enroll($student, $section, $year, min($start, $year->ends_on->toDateString()));
            }

            return $student;
        }, Sequences::RETRIES);

        return response()->json($this->present($student->refresh(), $user), 201);
    }

    public function show(Request $request, Student $student): JsonResponse
    {
        return response()->json($this->present($student, $this->currentUser($request)));
    }

    public function update(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);
        $student->update($this->validated($request, $user, $student));

        return response()->json($this->present($student->refresh(), $user));
    }

    /** The student leaves the school (moved away, finished, ...). */
    public function leave(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'left_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:255'],
            'alumni' => ['nullable', 'boolean'],
        ]);

        if ($student->status !== 'active') {
            abort(409, __('This student has already left.'));
        }

        if ($data['left_on'] < $student->admitted_on->toDateString()) {
            throw ValidationException::withMessages(['left_on' => __('The leaving day cannot be before the admission day.')]);
        }

        $status = $request->boolean('alumni') ? 'alumni' : 'left';

        DB::transaction(function () use ($student, $data, $status): void {
            $this->enrollments->endAll($student, $data['left_on']);
            $student->update([
                'status' => $status,
                'left_on' => $data['left_on'],
                'left_reason' => trim($data['reason']),
            ]);
        });

        return response()->json($this->present($student->refresh(), $this->currentUser($request)));
    }

    public function rejoin(Request $request, Student $student): JsonResponse
    {
        if ($student->status === 'active') {
            abort(409, __('This student is already active.'));
        }

        DB::transaction(function () use ($student): void {
            $this->limit->assertRoomForOne();
            $student->update(['status' => 'active', 'left_on' => null, 'left_reason' => null]);
        });

        return response()->json($this->present($student->refresh(), $this->currentUser($request)));
    }

    public function destroy(Student $student): JsonResponse
    {
        $student->delete();

        return response()->json(['ok' => true]);
    }

    /** Put the student in a section (first time, a move, or a same-day correction). */
    public function enroll(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'section' => ['required', 'string'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'year' => ['nullable', 'string'],
        ]);

        $year = isset($data['year'])
            ? (AcademicYear::query()->where('ulid', $data['year'])->first() ?? throw ValidationException::withMessages(['year' => __('Unknown school year.')]))
            : (Enrollments::currentYear() ?? throw ValidationException::withMessages(['year' => __('Add a school year first.')]));

        if ($data['starts_on'] < $student->admitted_on->toDateString()) {
            throw ValidationException::withMessages(['starts_on' => __('The date cannot be before the admission day.')]);
        }

        $this->enrollments->enroll($student, $this->section($data['section']), $year, $data['starts_on']);

        return response()->json($this->present($student->refresh(), $this->currentUser($request)));
    }

    /** Electives for the current year: only electives offered to the student's class. */
    public function setSubjects(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate(['subjects' => ['present', 'array', 'max:20'], 'subjects.*' => ['string', 'distinct']]);
        $year = Enrollments::currentYear() ?? abort(409, __('Add a school year first.'));
        $open = Enrollments::open($student, $year) ?? abort(409, __('Put the student in a section first.'));
        $classId = $open->section?->class_id;

        $offered = ClassSubject::query()->with('subject')->where('class_id', $classId)->where('is_elective', true)->get()
            ->filter(fn (ClassSubject $cs): bool => $cs->subject !== null)
            ->keyBy(fn (ClassSubject $cs): string => (string) $cs->subject?->ulid);

        $chosen = [];

        foreach ($data['subjects'] as $i => $ulid) {
            $cs = $offered->get($ulid) ?? throw ValidationException::withMessages(["subjects.$i" => __('This subject is not an elective of the class.')]);
            $chosen[$cs->subject_id] = (string) $cs->subject?->code;
        }

        DB::transaction(function () use ($student, $year, $chosen): void {
            $before = $this->electiveCodes($student, $year);
            StudentSubject::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)
                ->whereNotIn('subject_id', array_keys($chosen))->delete();

            foreach (array_keys($chosen) as $subjectId) {
                StudentSubject::query()->firstOrCreate(['student_id' => $student->id, 'subject_id' => $subjectId, 'academic_year_id' => $year->id]);
            }

            $after = $this->electiveCodes($student, $year);

            if ($before !== $after) {
                $this->activity->record('student.electives_changed', ['type' => 'student', 'id' => $student->ulid, 'label' => $student->activityLabel()], [
                    'electives' => ['old' => $before, 'new' => $after],
                ]);
            }
        });

        return response()->json($this->present($student->refresh(), $this->currentUser($request)));
    }

    /** Families found by their name or by a member's name (to join siblings together). */
    public function families(Request $request): JsonResponse
    {
        $q = trim((string) $request->validate(['search' => ['required', 'string', 'min:2', 'max:60']])['search']);
        $like = addcslashes($q, '%_\\').'%';

        $user = $this->currentUser($request);
        $found = Family::query()
            // Teachers find only families of students they may see.
            ->when(! $this->scope->seesAll($user), fn ($f) => $f->whereIn('id', $this->scope->apply(Student::query(), $user)->whereNotNull('family_id')->select('family_id')))
            ->where(fn ($w) => $w
                ->where('name', 'like', $like)
                ->orWhereHas('students', fn ($s) => $s->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)))
            ->with(['students' => fn ($s) => $s->orderBy('first_name')])
            ->orderBy('name')->orderBy('id')
            ->limit(10)
            ->get();

        return response()->json(['data' => $found->map(fn (Family $f): array => [
            'id' => $f->ulid,
            'name' => $f->name,
            'members' => $f->students->map(fn (Student $s): string => $s->fullName())->values()->all(),
        ])->values()]);
    }

    /** Puts the student in a family (siblings), in a new family, or in none. */
    public function setFamily(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'family' => ['nullable', 'string'],
            'new_family' => ['nullable', 'string', 'max:120', 'prohibits:family'],
        ]);

        DB::transaction(function () use ($student, $data): void {
            $old = $student->family;

            if (isset($data['new_family'])) {
                $family = Family::query()->create(['name' => trim($data['new_family'])]);
            } elseif (isset($data['family'])) {
                $family = Family::query()->where('ulid', $data['family'])->first() ?? throw ValidationException::withMessages(['family' => __('Unknown family.')]);
            } else {
                $family = null;
            }

            $student->update(['family_id' => $family?->id]);
            $this->activity->record('student.family_changed', ['type' => 'student', 'id' => $student->ulid, 'label' => $student->activityLabel()], [
                'family' => ['old' => $old?->name, 'new' => $family?->name],
            ]);

            // A family nobody belongs to any more is removed.
            if ($old !== null && $old->id !== $family?->id && ! Student::query()->withTrashed()->where('family_id', $old->id)->exists()) {
                $old->delete();
            }
        });

        return response()->json($this->present($student->refresh(), $this->currentUser($request)));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, User $user, ?Student $student = null): array
    {
        $this->fields->assertCanWrite($user, $request->all(), [
            'students.contact' => Student::CONTACT_FIELDS,
            'students.identity' => Student::IDENTITY_FIELDS,
        ]);

        $manual = $this->numbers->isManual();

        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'middle_name' => ['nullable', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'gender' => ['nullable', Rule::in(Student::GENDERS)],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'admitted_on' => [$student === null ? 'required' : 'sometimes', 'date_format:Y-m-d'],
            'student_no' => [
                // Manual numbers are needed when adding; an edit may leave them out but never empty them.
                ...match (true) {
                    ! $manual => ['nullable'],
                    $student === null => ['required'],
                    default => ['sometimes', 'required'],
                },
                'string', 'max:40', 'regex:/^[A-Za-z0-9\-\/_.]+$/',
                Rule::unique('students', 'student_no')->where('school_id', $this->context->idOrFail())->ignore($student?->id),
            ],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'national_id' => ['nullable', 'string', 'max:60'],
        ]);

        // In "auto" mode the number is never typed by hand.
        if (! $manual) {
            unset($data['student_no']);
        }

        foreach (['first_name', 'middle_name', 'last_name', 'address', 'phone', 'email', 'national_id', 'student_no'] as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $data[$key] = trim($data[$key]) === '' ? null : trim($data[$key]);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{id: string, name: string, student_no: string}>
     */
    private function possibleDuplicates(array $data): array
    {
        return array_values(Student::query()
            ->whereRaw('LOWER(first_name) = ?', [mb_strtolower((string) $data['first_name'])])
            ->whereRaw('LOWER(last_name) = ?', [mb_strtolower((string) $data['last_name'])])
            ->when(isset($data['date_of_birth']), fn ($q) => $q->where('date_of_birth', $data['date_of_birth']))
            ->limit(5)->get()
            ->map(fn (Student $s): array => ['id' => $s->ulid, 'name' => $s->fullName(), 'student_no' => $s->student_no])
            ->all());
    }

    private function section(string $ulid): Section
    {
        return Section::query()->where('ulid', $ulid)->first() ?? throw ValidationException::withMessages(['section' => __('Unknown section.')]);
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, array{id: string, name: string}>
     */
    private function currentSections(array $studentIds, ?AcademicYear $year): array
    {
        if ($year === null || $studentIds === []) {
            return [];
        }

        return Enrollment::query()->with('section.schoolClass')
            ->whereIn('student_id', $studentIds)->where('academic_year_id', $year->id)->whereNull('ends_on')
            ->get()
            ->mapWithKeys(fn (Enrollment $e): array => [$e->student_id => [
                'id' => (string) $e->section?->ulid,
                'name' => Enrollments::sectionLabel($e->section),
            ]])->all();
    }

    /**
     * @return list<string>
     */
    private function electiveCodes(Student $student, AcademicYear $year): array
    {
        $codes = StudentSubject::query()->with('subject')->where('student_id', $student->id)->where('academic_year_id', $year->id)->get()
            ->map(fn (StudentSubject $s): string => (string) $s->subject?->code)->all();
        sort($codes);

        return $codes;
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Student $student, User $user): array
    {
        $contact = $this->fields->level($user, 'students.contact');
        $identity = $this->fields->level($user, 'students.identity');
        $medical = $this->fields->level($user, 'students.medical');
        $documents = $this->fields->level($user, 'students.documents');
        $manages = $user->can('students.manage');
        $year = Enrollments::currentYear();
        $student->load(['family.students', 'guardianLinks.guardian', 'enrollments.section.schoolClass', 'enrollments.branch', 'enrollments.year']);

        $electives = $year === null ? [] : StudentSubject::query()->with('subject')
            ->where('student_id', $student->id)->where('academic_year_id', $year->id)->get()
            ->filter(fn (StudentSubject $s): bool => $s->subject !== null)
            ->map(fn (StudentSubject $s): array => ['id' => (string) $s->subject?->ulid, 'name' => (string) $s->subject?->name])->values()->all();

        $open = $year === null ? null : $student->enrollments->first(fn (Enrollment $e): bool => $e->academic_year_id === $year->id && $e->ends_on === null);
        $offered = $open?->section === null ? [] : ClassSubject::query()->with('subject')
            ->where('class_id', $open->section->class_id)->where('is_elective', true)->get()
            ->filter(fn (ClassSubject $cs): bool => $cs->subject !== null)
            ->map(fn (ClassSubject $cs): array => ['id' => (string) $cs->subject?->ulid, 'name' => (string) $cs->subject?->name])->values()->all();

        return [
            'id' => $student->ulid,
            'student_no' => $student->student_no,
            'first_name' => $student->first_name,
            'middle_name' => $student->middle_name,
            'last_name' => $student->last_name,
            'name' => $student->fullName(),
            'gender' => $student->gender,
            'date_of_birth' => $student->date_of_birth?->toDateString(),
            'status' => $student->status,
            'admitted_on' => $student->admitted_on->toDateString(),
            'left_on' => $student->left_on?->toDateString(),
            'left_reason' => $student->left_reason,
            'contact' => $contact->canView() ? ['address' => $student->address, 'phone' => $student->phone, 'email' => $student->email] : null,
            'national_id' => $identity->canView() ? $student->national_id : null,
            // The photo id changes with every new photo, so the browser never shows an old one.
            'photo' => $student->photo_file_id === null ? null : StoredFile::query()->whereKey($student->photo_file_id)->value('ulid'),
            'medical' => match (true) {
                $medical->canView() => StudentFileController::presentMedical($student->medical),
                // Class teachers: only the alert (allergies + conditions) of their own class.
                $this->scope->isClassTeacherOf($user, $student) => StudentFileController::presentMedicalAlert($student->medical),
                default => null,
            },
            'documents' => $documents->canView()
                ? $student->documents()->with('file')->get()->map(fn (StudentDocument $d): array => StudentFileController::presentDocument($d))->values()->all()
                : null,
            // "edit" needs both the field right and the right to change students.
            'can' => [
                'edit_contact' => $manages && $contact === FieldAccess::Edit,
                'edit_identity' => $manages && $identity === FieldAccess::Edit,
                'see_contact' => $contact->canView(),
                'see_identity' => $identity->canView(),
                'edit_medical' => $manages && $medical === FieldAccess::Edit,
                'see_medical' => $medical->canView(),
                'medical_alert_only' => ! $medical->canView() && $this->scope->isClassTeacherOf($user, $student),
                'edit_documents' => $manages && $documents === FieldAccess::Edit,
                'see_documents' => $documents->canView(),
            ],
            'family' => $student->family === null ? null : [
                'id' => $student->family->ulid,
                'name' => $student->family->name,
                'siblings' => $student->family->students->where('id', '!=', $student->id)
                    ->map(fn (Student $s): array => ['id' => $s->ulid, 'name' => $s->fullName(), 'student_no' => $s->student_no])->values(),
            ],
            'section' => $open === null ? null : [
                'id' => (string) $open->section?->ulid,
                'name' => Enrollments::sectionLabel($open->section),
                'branch' => $open->branch?->name,
                'since' => $open->starts_on->toDateString(),
            ],
            'enrollments' => $student->enrollments->map(fn (Enrollment $e): array => [
                'year' => $e->year?->name,
                'section' => Enrollments::sectionLabel($e->section),
                'branch' => $e->branch?->name,
                'starts_on' => $e->starts_on->toDateString(),
                'ends_on' => $e->ends_on?->toDateString(),
            ])->values(),
            'electives' => $electives,
            'electives_offered' => $offered,
            'guardians' => $student->guardianLinks
                ->filter(fn (StudentGuardian $l): bool => $l->guardian !== null)
                ->sortByDesc('is_primary')
                ->map(fn (StudentGuardian $l): array => GuardianController::presentLink($l, $contact, $identity))
                ->values(),
        ];
    }
}
