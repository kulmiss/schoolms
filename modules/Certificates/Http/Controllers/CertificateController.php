<?php

declare(strict_types=1);

namespace Modules\Certificates\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Search\NameSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\Section;
use Modules\Certificates\Issuer;
use Modules\Certificates\Models\CertificateIssue;
use Modules\Certificates\Models\CertificateTemplate;
use Modules\Certificates\Placeholders;
use Modules\Certificates\Templates;
use Modules\Students\Enrollments;
use Modules\Students\Models\Student;
use Modules\Students\StudentScope;

/**
 * Certificates and letters: templates, giving them out, the list of papers given, PDFs.
 * Only students the person may see can get a paper or appear in the list.
 */
final class CertificateController extends Controller
{
    public function __construct(
        private readonly Templates $templates,
        private readonly Issuer $issuer,
        private readonly StudentScope $scope,
    ) {}

    public function templates(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $sections = Section::query()->with('schoolClass')
            ->when(! $this->scope->seesAll($user), fn ($q) => $q->whereIn('id', $this->scope->sectionIds($user)))->get()
            ->filter(fn (Section $s): bool => $s->schoolClass !== null)
            ->sortBy(fn (Section $s): string => sprintf('%05d %s %s', $s->schoolClass->sort ?? 0, $s->schoolClass->name ?? '', $s->name));

        return response()->json([
            'data' => $this->templates->all()->map(fn (CertificateTemplate $t): array => $this->presentTemplate($t))->values()->all(),
            'placeholders' => Placeholders::KEYS,
            'sections' => $sections->map(fn (Section $s): array => ['id' => $s->ulid, 'label' => Enrollments::sectionLabel($s)])->values()->all(),
        ]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $data = $this->validTemplate($request, true);

        return response()->json($this->presentTemplate($this->templates->save(null, $data)), 201);
    }

    public function updateTemplate(Request $request, CertificateTemplate $template): JsonResponse
    {
        return response()->json($this->presentTemplate($this->templates->save($template, $this->validTemplate($request, false))));
    }

    public function destroyTemplate(CertificateTemplate $template): JsonResponse
    {
        $template->delete();

        return response()->json(null, 204);
    }

    /** Students to choose from: a section's current students, or a name/number search (also former students). */
    public function students(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validate(['section' => ['nullable', 'string'], 'q' => ['nullable', 'string', 'max:80']]);
        $query = $this->scope->apply(Student::query(), $user);

        if (isset($data['section'])) {
            $section = Section::query()->where('ulid', $data['section'])->firstOrFail();
            $year = Enrollments::currentYear();
            $query->whereHas('enrollments', fn ($e) => $e->where('section_id', $section->id)->whereNull('ends_on')
                ->when($year !== null, fn ($q) => $q->where('academic_year_id', $year?->id)));
        } elseif (mb_strlen(trim($data['q'] ?? '')) >= 2) {
            NameSearch::apply($query, (string) $data['q'], ['first_name', 'middle_name', 'last_name'], ['student_no']);
            $query->limit(30);
        } else {
            return response()->json(['data' => []]);
        }

        return response()->json(['data' => $query->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get()
            ->map(fn (Student $s): array => ['id' => $s->ulid, 'name' => $s->fullName(), 'number' => $s->student_no, 'status' => $s->status])
            ->values()->all()]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:80'], 'kind' => ['nullable', Rule::in(CertificateTemplate::KINDS)],
            'page' => ['nullable', 'integer', 'min:1']]);
        $visible = $this->scope->apply(Student::query()->withTrashed(), $user)->select('id');
        $query = CertificateIssue::query()->with('student')->whereIn('student_id', $visible)
            ->when(isset($data['kind']), fn ($q) => $q->where('kind', $data['kind']));
        $search = trim($data['q'] ?? '');

        if ($search !== '') {
            $students = Student::query()->withTrashed()->select('id');
            NameSearch::apply($students, $search, ['first_name', 'middle_name', 'last_name'], ['student_no']);
            $query->where(fn ($q) => $q->where('number', 'like', '%'.NameSearch::escape($search).'%')->orWhereIn('student_id', $students));
        }

        $page = $query->orderByDesc('id')->paginate(50);

        return response()->json([
            'data' => collect($page->items())->map(fn (CertificateIssue $i): array => $this->presentIssue($i))->values()->all(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validate(['template' => ['required', 'string'], 'students' => ['required', 'array', 'min:1', 'max:'.Issuer::MAX_AT_ONCE],
            'students.*' => ['string', 'distinct']]);
        $template = CertificateTemplate::query()->where('ulid', $data['template'])->first()
            ?? throw ValidationException::withMessages(['template' => __('Choose a template.')]);
        $students = $this->visibleStudents($user, $data['students']);
        $issued = $this->issuer->issue($user, $template, $students);

        return response()->json(['data' => array_map(fn (CertificateIssue $i): array => $this->presentIssue($i->load('student')), $issued)], 201);
    }

    public function revoke(Request $request, CertificateIssue $issue): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->visible($user, $issue);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->issuer->revoke($user, $issue, trim($data['reason']));

        return response()->json($this->presentIssue($issue->refresh()->load('student')));
    }

    /** The PDF of papers already given (one kind and size at a time). */
    public function pdf(Request $request): Response
    {
        $user = $this->currentUser($request);
        $data = $request->validate(['issues' => ['required', 'string', 'max:6000']]);
        $ids = array_values(array_unique(array_filter(explode(',', $data['issues']))));

        if ($ids === [] || count($ids) > Issuer::MAX_AT_ONCE) {
            throw ValidationException::withMessages(['issues' => __('Choose 1 to :max papers.', ['max' => Issuer::MAX_AT_ONCE])]);
        }

        $visible = $this->scope->apply(Student::query()->withTrashed(), $user)->select('id');
        $issues = CertificateIssue::query()->with('student')->whereIn('ulid', $ids)->whereIn('student_id', $visible)->orderBy('id')->get();

        if ($issues->count() !== count($ids)) {
            abort(404);
        }

        if ($issues->pluck('kind')->unique()->count() > 1 || $issues->pluck('paper')->unique()->count() > 1) {
            throw ValidationException::withMessages(['issues' => __('Print certificates and letters separately.')]);
        }

        $first = $issues->firstOrFail();
        $name = Str::slug(str_replace('/', '-', $issues->count() === 1 ? $first->number : $first->title)) ?: 'certificates';

        return response($this->issuer->pdf($issues), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** A sample of a template for one student: nothing is saved and no number is used. */
    public function preview(Request $request): Response
    {
        $user = $this->currentUser($request);
        $data = $request->validate(['template' => ['required', 'string'], 'student' => ['required', 'string']]);
        $template = CertificateTemplate::query()->where('ulid', $data['template'])->firstOrFail();
        $student = $this->visibleStudents($user, [$data['student']])->firstOrFail();
        $sample = $this->issuer->sample($template, $student);

        return response($this->issuer->pdf(collect([$sample])), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="preview.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @param  list<string>  $ulids
     * @return Collection<int, Student>
     */
    private function visibleStudents(User $user, array $ulids): Collection
    {
        $found = $this->scope->apply(Student::query(), $user)->whereIn('ulid', $ulids)->get()->keyBy('ulid');

        if ($found->count() !== count($ulids)) {
            throw ValidationException::withMessages(['students' => __('Some students were not found. Reload the page.')]);
        }

        // Keep the order the person chose.
        return collect($ulids)->map(fn (string $id): Student => $found->get($id) ?? throw new \LogicException('Checked above.'))->values();
    }

    private function visible(User $user, CertificateIssue $issue): void
    {
        $student = Student::query()->withTrashed()->find($issue->student_id);
        $student !== null && $this->scope->canSee($user, $student) || abort(404);
    }

    /**
     * @return array{kind: string, name: string, title: string, body: string, signers: list<string>, paper: string}
     */
    private function validTemplate(Request $request, bool $new): array
    {
        $request->validate([
            'kind' => [$new ? 'required' : 'prohibited', Rule::in(CertificateTemplate::KINDS)],
            'name' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:3000'],
            'signers' => ['present', 'array', 'max:'.Templates::MAX_SIGNERS],
            'signers.*' => ['nullable', 'string', 'max:40'],
            'paper' => ['required', Rule::in(CertificateTemplate::PAPERS)],
        ]);

        return [
            'kind' => $request->string('kind', 'letter')->toString(),
            'name' => $request->string('name')->toString(),
            'title' => $request->string('title')->toString(),
            'body' => $request->string('body')->toString(),
            'signers' => array_values(array_map(fn (mixed $s): string => is_string($s) ? $s : '', $request->array('signers'))),
            'paper' => $request->string('paper')->toString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentTemplate(CertificateTemplate $t): array
    {
        return ['id' => $t->ulid, 'kind' => $t->kind, 'name' => $t->name, 'title' => $t->title, 'body' => $t->body,
            'signers' => $t->signers, 'paper' => $t->paper, 'built_in' => $t->built_in !== null];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentIssue(CertificateIssue $i): array
    {
        return [
            'id' => $i->ulid, 'number' => $i->number, 'kind' => $i->kind, 'title' => $i->title, 'paper' => $i->paper,
            'issued_on' => $i->issued_on->toDateString(),
            'student' => ['id' => $i->student?->ulid, 'name' => $i->student?->fullName() ?? '', 'number' => $i->student?->student_no],
            'revoked' => $i->revoked_at === null ? null : ['at' => $i->revoked_at->toIso8601String(), 'reason' => $i->revoked_reason],
        ];
    }
}
