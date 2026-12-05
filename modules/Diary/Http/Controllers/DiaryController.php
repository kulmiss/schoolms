<?php

declare(strict_types=1);

namespace Modules\Diary\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Diary\DiaryBook;
use Modules\Diary\Models\DiaryEntry;
use Modules\Students\Families;
use Modules\Students\Models\Student;

/** Class diary for staff, and for families where the class shows it (D160). */
final class DiaryController extends Controller
{
    private const PER_PAGE = 40;

    public function __construct(
        private readonly DiaryBook $book,
        private readonly Families $families,
    ) {}

    public function options(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $scope = $this->book->sectionScope($user);
        $sections = Section::query()->with('schoolClass')->when($scope !== null, fn ($q) => $q->whereIn('id', $scope))->get()
            ->sortBy(fn (Section $s): string => $s->label())->values();
        $subjects = ClassSubject::query()->with('subject')->whereIn('class_id', $sections->pluck('class_id')->unique())->get()
            ->groupBy('class_id');

        return response()->json(['manages' => $this->book->manages($user),
            'sections' => array_values($sections->map(fn (Section $s): array => ['id' => $s->ulid, 'name' => $s->label(),
                'subjects' => array_values(($subjects->get($s->class_id) ?? collect())->map(fn ($cs): ?array => $cs->subject === null ? null
                    : ['id' => $cs->subject->ulid, 'name' => $cs->subject->name])->filter()->sortBy('name')->values()->all())])->all())]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validate(['section' => ['nullable', 'string', 'max:30'], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $scope = $this->book->sectionScope($user);
        $page = (int) ($data['page'] ?? 1);
        $list = DiaryEntry::query()->with(['section.schoolClass', 'subject', 'membership.user:id,name'])
            ->when($scope !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('section_id', $scope)
                ->orWhere('membership_id', $this->book->membershipOf($user) ?? 0)))
            ->when(isset($data['section']), fn ($q) => $q->where('section_id', Section::query()->where('ulid', $data['section'])->value('id') ?? 0))
            ->orderByDesc('on_date')->orderByDesc('id')->forPage($page, self::PER_PAGE + 1)->get();

        return response()->json(['more' => $list->count() > self::PER_PAGE, 'data' => $this->present($list->take(self::PER_PAGE), $user, true)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['lesson' => ['nullable', 'string', 'max:30'], 'section' => ['required_without:lesson', 'nullable', 'string', 'max:30'],
            'subject' => ['nullable', 'string', 'max:30'], 'on_date' => ['required', 'date_format:Y-m-d'], 'taught' => ['required', 'string', 'max:2000']]);
        $entry = $this->book->write($this->currentUser($request), ['lesson' => $data['lesson'] ?? null, 'section' => $data['section'] ?? null,
            'subject' => $data['subject'] ?? null, 'on_date' => (string) $data['on_date'], 'taught' => $this->text($data['taught'])]);

        return response()->json(['id' => $entry->ulid], 201);
    }

    public function update(Request $request, DiaryEntry $entry): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->book->mayChange($user, $entry) || abort(403);
        $this->book->change($entry, $this->text($request->validate(['taught' => ['required', 'string', 'max:2000']])['taught']));

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, DiaryEntry $entry): JsonResponse
    {
        $this->book->mayChange($this->currentUser($request), $entry) || abort(403);
        $entry->delete();

        return response()->json(['ok' => true]);
    }

    /** Classes whose diary families see (D160). */
    public function visibility(): JsonResponse
    {
        $visible = $this->book->visibleClasses();

        return response()->json(['data' => array_values(SchoolClass::query()->orderBy('sort')->orderBy('name')->get()
            ->map(fn (SchoolClass $c): array => ['id' => $c->ulid, 'name' => $c->name, 'visible' => in_array($c->ulid, $visible, true)])->all())]);
    }

    public function saveVisibility(Request $request): JsonResponse
    {
        $data = $request->validate(['classes' => ['present', 'array', 'max:500'], 'classes.*' => ['string', 'max:30']]);
        $this->book->setVisibleClasses(array_values(array_map(strval(...), (array) $data['classes'])));

        return $this->visibility();
    }

    /** The student and their parents, when the class shows its diary. */
    public function portal(Request $request, Student $student): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->families->mayView($user, $student->id) || abort(404);
        $list = $this->book->forStudent($student);

        return response()->json(['shown' => $list !== null, 'data' => $list === null ? [] : $this->present($list, $user, false)]);
    }

    private function text(mixed $value): string
    {
        $text = trim((string) $value);

        return $text !== '' ? $text : throw ValidationException::withMessages(['taught' => __('Write what was taught.')]);
    }

    /**
     * @param  Collection<int, DiaryEntry>  $list
     * @return list<array<string, mixed>>
     */
    private function present(Collection $list, User $user, bool $staff): array
    {
        return array_values($list->map(fn (DiaryEntry $e): array => ['id' => $e->ulid, 'on_date' => $e->on_date->toDateString(),
            'subject' => $e->subject?->name, 'lesson' => $e->lesson, 'taught' => $e->taught]
            + ($staff ? ['section' => $e->section?->label(), 'by' => $e->membership?->user?->name, 'can_change' => $this->book->mayChange($user, $e)] : []))->all());
    }
}
