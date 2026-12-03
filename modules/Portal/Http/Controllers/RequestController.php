<?php

declare(strict_types=1);

namespace Modules\Portal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Certificates\Models\CertificateTemplate;
use Modules\Portal\Models\ParentRequest;
use Modules\Portal\RequestDesk;
use Modules\Students\Models\Student;

/** Parent requests: parents ask, the office answers (D134, D136). */
final class RequestController extends Controller
{
    private const PER_PAGE = 30;

    public function __construct(private readonly RequestDesk $desk) {}

    /** Letter types a parent can ask for. */
    public function options(): JsonResponse
    {
        return response()->json(['letters' => $this->desk->letterTypes()
            ->map(fn (CertificateTemplate $t): array => ['id' => $t->ulid, 'name' => $t->name])->values()->all()]);
    }

    public function mine(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);

        return response()->json(['data' => $this->present(ParentRequest::query()->where('parent_user_id', $user->id)
            ->orderByDesc('id')->limit(50)->get())]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student' => ['required', 'string', 'max:30'],
            'kind' => ['required', Rule::in(ParentRequest::KINDS)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:500'],
            'template' => ['nullable', 'string', 'max:30'],
        ]);
        $made = $this->desk->ask($this->currentUser($request), ['student' => (string) $data['student'], 'kind' => (string) $data['kind'],
            'from' => $data['from'] ?? null, 'to' => $data['to'] ?? null, 'reason' => trim((string) $data['reason']),
            'template' => isset($data['template']) ? (string) $data['template'] : null]);

        return response()->json($this->present(collect([$made]))[0], 201);
    }

    public function letter(Request $request, ParentRequest $parentRequest): Response
    {
        $parentRequest->parent_user_id === $this->currentUser($request)->id || abort(404);
        $issue = $this->desk->issuedLetter($parentRequest) ?? abort(404);

        return response($this->desk->pdf($issue), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.(Str::slug($issue->number) ?: 'letter').'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** The office's list: waiting first (or all). */
    public function inbox(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['waiting', 'all'])], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $page = (int) ($data['page'] ?? 1);
        $list = ParentRequest::query()->when(($data['status'] ?? 'waiting') === 'waiting', fn ($q) => $q->where('status', 'waiting'))
            ->orderByDesc('id')->forPage($page, self::PER_PAGE + 1)->get();

        return response()->json(['more' => $list->count() > self::PER_PAGE, 'data' => $this->present($list->take(self::PER_PAGE))]);
    }

    public function decide(Request $request, ParentRequest $parentRequest): JsonResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:255']]);
        $note = trim((string) ($data['note'] ?? ''));
        $done = $this->desk->decide($this->currentUser($request), $parentRequest, (bool) $data['approve'], $note === '' ? null : $note);

        return response()->json($this->present(collect([$done]))[0]);
    }

    /**
     * @param  Collection<int, ParentRequest>  $list
     * @return list<array<string, mixed>>
     */
    private function present(Collection $list): array
    {
        $students = Student::withTrashed()->whereIn('id', $list->pluck('student_id'))->get(['id', 'ulid', 'first_name', 'last_name'])->keyBy('id');
        $parents = User::query()->whereIn('id', $list->pluck('parent_user_id'))->pluck('name', 'id');
        $templates = CertificateTemplate::query()->whereIn('id', $list->pluck('template_id')->filter())->pluck('name', 'id');

        return array_values($list->map(function (ParentRequest $r) use ($students, $parents, $templates): array {
            $student = $students->get($r->student_id);

            return [
                'id' => $r->ulid, 'kind' => $r->kind, 'status' => $r->status,
                'student' => ['id' => $student?->ulid, 'name' => trim(($student->first_name ?? '').' '.($student->last_name ?? ''))],
                'parent' => (string) ($parents[$r->parent_user_id] ?? ''),
                'from' => $r->from_on?->toDateString(), 'to' => $r->to_on?->toDateString(),
                'letter' => $r->template_id === null ? null : ($templates[$r->template_id] ?? null),
                'reason' => $r->reason, 'note' => $r->decision_note,
                'asked_at' => $r->created_at->toIso8601String(), 'decided_at' => $r->decided_at?->toIso8601String(),
                'has_letter' => $r->status === 'approved' && $this->desk->issuedLetter($r) !== null,
            ];
        })->all());
    }
}
