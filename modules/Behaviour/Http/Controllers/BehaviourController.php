<?php

declare(strict_types=1);

namespace Modules\Behaviour\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\User;
use App\Settings\SchoolSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\Section;
use Modules\Academic\Teaching;
use Modules\Behaviour\BehaviourBook;
use Modules\Behaviour\Models\BehaviourCategory;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Students\Enrollments;
use Modules\Students\Families;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/** Behaviour: staff write and see records; families see the shared ones (D145–D148). */
final class BehaviourController extends Controller
{
    private const PER_PAGE = 30;

    public function __construct(
        private readonly BehaviourBook $book,
        private readonly Teaching $teaching,
        private readonly Families $families,
        private readonly SchoolSettings $settings,
    ) {}

    /** Sections to pick students from, and the categories in use. */
    public function options(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $sections = $this->book->manages($user) ? Section::query()->with('schoolClass')->get()
            : Section::query()->with('schoolClass')->whereIn('id', $this->teaching->sectionsOf($this->book->membershipOf($user)))->get();

        return response()->json([
            'sections' => array_values($sections->sortBy(fn (Section $s): string => $s->label())
                ->map(fn (Section $s): array => ['id' => $s->ulid, 'name' => $s->label()])->values()->all()),
            'categories' => $this->presentCategories($this->book->categories()->where('active', true)),
            'tell_parents' => $this->settings->bool('behaviour.tell_parents'),
        ]);
    }

    public function students(Request $request, Section $section): JsonResponse
    {
        $user = $this->currentUser($request);
        $year = Enrollments::currentYear();
        $ids = $year === null ? [] : Enrollment::query()->where('academic_year_id', $year->id)->where('section_id', $section->id)
            ->whereNull('ends_on')->pluck('student_id')->map(intval(...))->all();
        $scope = $this->book->studentScope($user);
        $ids = $scope === null ? $ids : array_intersect($ids, $scope);
        $ids !== [] || $this->book->manages($user) || abort(404);

        return response()->json(['data' => array_values(Student::query()->whereIn('id', $ids)->orderBy('first_name')->orderBy('last_name')->get()
            ->map(fn (Student $s): array => ['id' => $s->ulid, 'name' => $s->fullName()])->all())]);
    }

    /** Staff list: the students in their scope, and what they wrote. */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validate(['student' => ['nullable', 'string', 'max:30'], 'kind' => ['nullable', Rule::in(['merit', 'incident'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $page = (int) ($data['page'] ?? 1);
        $query = BehaviourRecord::query()->with(['category', 'student']);
        $scope = $this->book->studentScope($user);

        if ($scope !== null) {
            $query->where(fn ($q) => $q->whereIn('student_id', $scope)->orWhere('recorded_by', $this->book->membershipOf($user) ?? 0));
        }

        if (isset($data['student'])) {
            $query->where('student_id', Student::query()->where('ulid', $data['student'])->value('id') ?? 0);
        }

        if (isset($data['kind'])) {
            $query->where('kind', $data['kind']);
        }

        $list = $query->orderByDesc('happened_on')->orderByDesc('id')->forPage($page, self::PER_PAGE + 1)->get();

        return response()->json(['more' => $list->count() > self::PER_PAGE, 'data' => $this->present($list->take(self::PER_PAGE), $user, true)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['students' => ['required', 'array', 'min:1', 'max:60'], 'students.*' => ['string', 'max:30']]);
        $made = $this->book->record($this->currentUser($request), array_values(array_map(strval(...), (array) $data['students'])), $this->input($request));

        return response()->json(['count' => count($made)], 201);
    }

    public function update(Request $request, BehaviourRecord $record): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->book->mayChange($user, $record) || abort(403);
        $this->book->change($record, $this->input($request));

        return response()->json($this->present(collect([$record->load(['category', 'student'])]), $user, true)[0]);
    }

    public function destroy(Request $request, BehaviourRecord $record): JsonResponse
    {
        $this->book->mayChange($this->currentUser($request), $record) || abort(403);
        $record->delete();

        return response()->json(['ok' => true]);
    }

    /** Portal: the shared records of one student (the student, their parents) (D147). */
    public function portal(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->families->mayView($user, $student->id) || abort(404);

        return response()->json(['data' => $this->present($this->book->forFamily($student->id), $user, false)]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => $this->presentCategories($this->book->categories())]);
    }

    public function addCategory(Request $request): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(['merit', 'incident'])], 'name' => ['required', 'string', 'max:80']]);
        $this->book->categories();
        $category = BehaviourCategory::query()->create(['kind' => $data['kind'], 'name' => $this->name($data['name'], (string) $data['kind'], null),
            'position' => (int) BehaviourCategory::query()->where('kind', $data['kind'])->max('position') + 1]);

        return response()->json($this->presentCategories(collect([$category]))[0], 201);
    }

    public function saveCategory(Request $request, BehaviourCategory $category): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'active' => ['required', 'boolean']]);
        $category->update(['name' => $this->name($data['name'], $category->kind, $category->id), 'active' => (bool) $data['active']]);

        return response()->json($this->presentCategories(collect([$category]))[0]);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['tell_parents' => $this->settings->bool('behaviour.tell_parents')]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate(['tell_parents' => ['required', 'boolean']]);
        $this->settings->update(['behaviour.tell_parents' => (bool) $data['tell_parents']]);

        return $this->settings();
    }

    private function name(mixed $raw, string $kind, ?int $except): string
    {
        $name = trim((string) $raw);
        $name !== '' || throw ValidationException::withMessages(['name' => __('Write a name.')]);
        $taken = BehaviourCategory::query()->where('kind', $kind)->when($except !== null, fn ($q) => $q->whereKeyNot($except))->pluck('name')
            ->contains(fn (string $n): bool => mb_strtolower($n) === mb_strtolower($name));
        ! $taken || throw ValidationException::withMessages(['name' => __('This name is already used.')]);

        return $name;
    }

    /**
     * @return array{category: string, happened_on: string, details: string|null, staff_note: string|null, shared: bool, tell_parents: bool}
     */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'category' => ['required', 'string', 'max:30'],
            'happened_on' => ['required', 'date_format:Y-m-d'],
            'details' => ['nullable', 'string', 'max:2000'],
            'staff_note' => ['nullable', 'string', 'max:2000'],
            'shared' => ['required', 'boolean'],
            'tell_parents' => ['required', 'boolean'],
        ]);
        $text = fn (mixed $v): ?string => trim((string) $v) === '' ? null : trim((string) $v);

        return ['category' => (string) $data['category'], 'happened_on' => (string) $data['happened_on'], 'details' => $text($data['details'] ?? null),
            'staff_note' => $text($data['staff_note'] ?? null), 'shared' => (bool) $data['shared'], 'tell_parents' => (bool) $data['tell_parents']];
    }

    /**
     * @param  Collection<int, BehaviourCategory>  $list
     * @return list<array<string, mixed>>
     */
    private function presentCategories(Collection $list): array
    {
        return array_values($list->map(fn (BehaviourCategory $c): array => ['id' => $c->ulid, 'kind' => $c->kind, 'name' => $c->name,
            'active' => $c->active])->values()->all());
    }

    /**
     * @param  Collection<int, BehaviourRecord>  $list
     * @return list<array<string, mixed>>
     */
    private function present(Collection $list, User $user, bool $staff): array
    {
        $writers = $staff ? Membership::withTrashed()->with('user:id,name')->whereIn('id', $list->pluck('recorded_by')->filter())->get()
            ->mapWithKeys(fn (Membership $m): array => [$m->id => (string) ($m->user->name ?? '')]) : collect();

        return array_values($list->map(fn (BehaviourRecord $r): array => ['id' => $r->ulid, 'kind' => $r->kind, 'category' => $r->category?->name,
            'happened_on' => $r->happened_on->toDateString(), 'details' => $r->details]
            + ($staff ? ['category_id' => $r->category?->ulid, 'student' => $r->student?->fullName(), 'student_id' => $r->student?->ulid,
                'staff_note' => $r->staff_note, 'shared' => $r->shared, 'tell_parents' => $r->tell_parents, 'told' => $r->told_at !== null,
                'by' => $writers[$r->recorded_by ?? 0] ?? null, 'can_change' => $this->book->mayChange($user, $r)] : []))->all());
    }
}
