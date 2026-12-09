<?php

declare(strict_types=1);

namespace Modules\LessonPlans\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\User;
use App\Settings\SchoolSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\Subject;
use Modules\LessonPlans\Models\LessonPlan;
use Modules\LessonPlans\PlanBook;

/** Lesson plans: teachers write theirs; reviewers see all and approve when the school asks (D159). */
final class PlanController extends Controller
{
    private const PER_PAGE = 30;

    public function __construct(
        private readonly PlanBook $book,
        private readonly SchoolSettings $settings,
    ) {}

    public function options(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);

        return response()->json(['approval' => $this->book->approvalOn(), 'reviews' => $this->book->reviews($user),
            'this_week' => $this->book->weekOf(now()->toDateString()),
            'sections' => array_values($this->book->options($user)->map(fn (array $o): array => ['id' => $o['section']->ulid, 'name' => $o['section']->label(),
                'subjects' => $o['subjects']->map(fn (Subject $s): array => ['id' => $s->ulid, 'name' => $s->name])->values()->all()])->all())]);
    }

    /** Mine, or everyone's for reviewers (?all=1), newest week first; filter by week and status. */
    public function index(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validate(['all' => ['nullable', 'boolean'], 'week' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', Rule::in(['draft', 'submitted', 'approved', 'returned'])], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $all = (bool) ($data['all'] ?? false);
        $all && ! $this->book->reviews($user) && abort(403);
        $page = (int) ($data['page'] ?? 1);
        $list = LessonPlan::query()->with(['section.schoolClass', 'subject', 'membership.user:id,name'])
            ->when(! $all, fn ($q) => $q->where('membership_id', $this->book->membershipOf($user) ?? 0))
            ->when(isset($data['week']), fn ($q) => $q->where('week_of', $this->book->weekOf((string) $data['week'])))
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->orderByDesc('week_of')->orderByDesc('id')->forPage($page, self::PER_PAGE + 1)->get();

        return response()->json(['more' => $list->count() > self::PER_PAGE, 'data' => $this->present($list->take(self::PER_PAGE), $user)]);
    }

    public function store(Request $request): JsonResponse
    {
        $plan = $this->book->save($this->currentUser($request), null, $this->input($request));

        return response()->json($this->present(collect([$plan->load(['section.schoolClass', 'subject', 'membership.user:id,name'])]),
            $this->currentUser($request))[0], 201);
    }

    public function show(Request $request, LessonPlan $plan): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->book->maySee($user, $plan) || abort(404);

        return response()->json($this->present(collect([$plan->load(['section.schoolClass', 'subject', 'membership.user:id,name'])]), $user)[0]);
    }

    public function update(Request $request, LessonPlan $plan): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->book->mayChange($user, $plan) || abort(403);
        $this->book->save($user, $plan, $this->input($request));

        return $this->show($request, $plan->refresh());
    }

    public function submit(Request $request, LessonPlan $plan): JsonResponse
    {
        $this->book->mayChange($this->currentUser($request), $plan) || abort(403);
        $this->book->submit($plan);

        return response()->json(['ok' => true]);
    }

    public function review(Request $request, LessonPlan $plan): JsonResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:2000']]);
        $note = trim((string) ($data['note'] ?? ''));
        $this->book->review($this->currentUser($request), $plan, (bool) $data['approve'], $note === '' ? null : $note);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, LessonPlan $plan): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->book->mayChange($user, $plan) || $this->book->reviews($user) || abort(403);
        $plan->delete();

        return response()->json(['ok' => true]);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['approval' => $this->book->approvalOn()]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate(['approval' => ['required', 'boolean']]);
        $this->settings->update(['lessonplans.approval' => (bool) $data['approval']]);

        return $this->settings();
    }

    /**
     * @return array{section: string, subject: string, week_of: string, topic: string, objectives: string|null, activities: string|null,
     *     resources: string|null, assessment: string|null}
     */
    private function input(Request $request): array
    {
        $data = $request->validate(['section' => ['required', 'string', 'max:30'], 'subject' => ['required', 'string', 'max:30'],
            'week_of' => ['required', 'date_format:Y-m-d'], 'topic' => ['required', 'string', 'max:160'],
            'objectives' => ['nullable', 'string', 'max:5000'], 'activities' => ['nullable', 'string', 'max:5000'],
            'resources' => ['nullable', 'string', 'max:5000'], 'assessment' => ['nullable', 'string', 'max:5000']]);
        $text = fn (mixed $v): ?string => trim((string) $v) === '' ? null : trim((string) $v);
        $topic = trim((string) $data['topic']);
        $topic !== '' || throw ValidationException::withMessages(['topic' => __('Write the topic.')]);

        return ['section' => (string) $data['section'], 'subject' => (string) $data['subject'], 'week_of' => (string) $data['week_of'], 'topic' => $topic,
            'objectives' => $text($data['objectives'] ?? null), 'activities' => $text($data['activities'] ?? null),
            'resources' => $text($data['resources'] ?? null), 'assessment' => $text($data['assessment'] ?? null)];
    }

    /**
     * @param  Collection<int, LessonPlan>  $list
     * @return list<array<string, mixed>>
     */
    private function present(Collection $list, User $user): array
    {
        $reviewers = Membership::withTrashed()->with('user:id,name')->whereIn('id', $list->pluck('reviewed_by')->filter())->get()
            ->mapWithKeys(fn (Membership $m): array => [$m->id => (string) ($m->user->name ?? '')]);
        $mine = $this->book->membershipOf($user);

        return array_values($list->map(fn (LessonPlan $p): array => ['id' => $p->ulid, 'section' => $p->section?->label(), 'section_id' => $p->section?->ulid,
            'subject' => $p->subject?->name, 'subject_id' => $p->subject?->ulid, 'week_of' => $p->week_of->toDateString(), 'topic' => $p->topic,
            'objectives' => $p->objectives, 'activities' => $p->activities, 'resources' => $p->resources, 'assessment' => $p->assessment,
            'status' => $p->status, 'review_note' => $p->review_note, 'reviewed_by' => $reviewers[$p->reviewed_by ?? 0] ?? null,
            'by' => $p->membership?->user?->name, 'own' => $p->membership_id === $mine])->all());
    }
}
