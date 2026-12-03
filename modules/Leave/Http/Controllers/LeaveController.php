<?php

declare(strict_types=1);

namespace Modules\Leave\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Leave\LeaveBook;
use Modules\Leave\Models\LeaveRequest;
use Modules\Leave\Models\LeaveType;

/** Staff leave: my balances and requests; approvers decide and keep the leave types (D157–D158). */
final class LeaveController extends Controller
{
    private const PER_PAGE = 30;

    public function __construct(
        private readonly LeaveBook $book,
        private readonly Access $access,
    ) {}

    public function mine(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $membership = $this->access->membership($user) ?? abort(403);
        $year = $this->year($request);

        return response()->json([
            'year' => $year === null ? null : ['id' => $year->ulid, 'name' => $year->name],
            'years' => $this->years(),
            'types' => $this->presentTypes($this->book->types()->where('active', true)),
            'balances' => $year === null ? [] : array_map(fn (array $b): array => ['type' => $b['type']->name, 'paid' => $b['type']->paid,
                'allowed' => $b['allowed'], 'taken' => $b['taken'], 'waiting' => $b['waiting'], 'left' => $b['left']],
                array_values(array_filter($this->book->balances($membership->id, $year), fn (array $b): bool => $b['type']->active || $b['taken'] + $b['waiting'] > 0))),
            'requests' => $this->present(LeaveRequest::query()->with('type')->where('membership_id', $membership->id)
                ->orderByDesc('starts_on')->orderByDesc('id')->limit(50)->get(), $user->id),
            'can_approve' => $this->book->mayApprove($user),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => ['required', 'string', 'max:30'], 'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d'], 'reason' => ['nullable', 'string', 'max:1000']]);
        $reason = trim((string) ($data['reason'] ?? ''));
        $made = $this->book->request($this->currentUser($request), ['type' => (string) $data['type'], 'starts_on' => (string) $data['starts_on'],
            'ends_on' => (string) $data['ends_on'], 'reason' => $reason === '' ? null : $reason]);

        return response()->json(['id' => $made->ulid, 'days' => $made->days], 201);
    }

    public function cancel(Request $request, LeaveRequest $leave): JsonResponse
    {
        $user = $this->currentUser($request);
        $leave->membership_id === $this->access->membership($user)?->id || $this->book->mayApprove($user) || abort(404);
        $this->book->cancel($user, $leave);

        return response()->json(['ok' => true]);
    }

    /** Approvers: everyone's requests (waiting first). */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(['pending', 'approved', 'refused', 'cancelled'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $page = (int) ($data['page'] ?? 1);
        $list = LeaveRequest::query()->with(['type', 'membership.user:id,name'])
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('starts_on')->orderByDesc('id')
            ->forPage($page, self::PER_PAGE + 1)->get();
        $shown = $list->take(self::PER_PAGE);
        $left = [];

        foreach ($shown->where('status', LeaveRequest::PENDING) as $r) {
            $year = AcademicYear::query()->find($r->academic_year_id);

            if ($year instanceof AcademicYear) {
                foreach ($this->book->balances($r->membership_id, $year) as $b) {
                    if ($b['type']->id === $r->leave_type_id) {
                        $left[$r->id] = $b['left'];
                    }
                }
            }
        }

        return response()->json(['more' => $list->count() > self::PER_PAGE, 'data' => array_map(
            fn (array $row, LeaveRequest $r): array => $row + ['name' => (string) $r->membership?->user?->name, 'left' => $left[$r->id] ?? null],
            $this->present($shown, $this->currentUser($request)->id), array_values($shown->all()))]);
    }

    public function decide(Request $request, LeaveRequest $leave): JsonResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:1000']]);
        $note = trim((string) ($data['note'] ?? ''));
        $this->book->decide($this->currentUser($request), $leave, (bool) $data['approve'], $note === '' ? null : $note);

        return response()->json(['ok' => true]);
    }

    public function types(): JsonResponse
    {
        return response()->json(['data' => $this->presentTypes($this->book->types())]);
    }

    public function addType(Request $request): JsonResponse
    {
        $data = $this->typeInput($request, null);
        $this->book->types();
        $type = LeaveType::query()->create($data + ['position' => (int) LeaveType::query()->max('position') + 1]);

        return response()->json($this->presentTypes(collect([$type]))[0], 201);
    }

    public function saveType(Request $request, LeaveType $type): JsonResponse
    {
        $type->update($this->typeInput($request, $type->id) + $request->validate(['active' => ['required', 'boolean']]));

        return response()->json($this->presentTypes(collect([$type->refresh()]))[0]);
    }

    /**
     * @return array{name: string, days_per_year: int|null, paid: bool}
     */
    private function typeInput(Request $request, ?int $except): array
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'days_per_year' => ['nullable', 'integer', 'min:0', 'max:365'],
            'paid' => ['required', 'boolean']]);
        $name = trim((string) $data['name']);
        $name !== '' || throw ValidationException::withMessages(['name' => __('Write a name.')]);
        $taken = LeaveType::query()->when($except !== null, fn ($q) => $q->whereKeyNot($except))->pluck('name')
            ->contains(fn (string $n): bool => mb_strtolower($n) === mb_strtolower($name));
        ! $taken || throw ValidationException::withMessages(['name' => __('This name is already used.')]);

        return ['name' => $name, 'days_per_year' => isset($data['days_per_year']) ? (int) $data['days_per_year'] : null, 'paid' => (bool) $data['paid']];
    }

    private function year(Request $request): ?AcademicYear
    {
        $id = $request->validate(['year' => ['nullable', 'string', 'max:30']])['year'] ?? null;

        return $id !== null ? AcademicYear::query()->where('ulid', $id)->first()
            : (AcademicYear::query()->where('is_current', true)->first() ?? $this->book->yearOf(now()->toDateString()));
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private function years(): array
    {
        return array_values(AcademicYear::query()->orderByDesc('starts_on')->get()->map(fn (AcademicYear $y): array => ['id' => $y->ulid, 'name' => $y->name])->all());
    }

    /**
     * @param  Collection<int, LeaveType>  $list
     * @return list<array<string, mixed>>
     */
    private function presentTypes(Collection $list): array
    {
        return array_values($list->map(fn (LeaveType $t): array => ['id' => $t->ulid, 'name' => $t->name, 'days_per_year' => $t->days_per_year,
            'paid' => $t->paid, 'active' => $t->active])->values()->all());
    }

    /**
     * @param  Collection<int, LeaveRequest>  $list
     * @return list<array<string, mixed>>
     */
    private function present(Collection $list, int $viewer): array
    {
        $deciders = Membership::withTrashed()->with('user:id,name')->whereIn('id', $list->pluck('decided_by')->filter())->get()
            ->mapWithKeys(fn (Membership $m): array => [$m->id => (string) ($m->user->name ?? '')]);

        return array_values($list->map(fn (LeaveRequest $r): array => ['id' => $r->ulid, 'type' => $r->type?->name, 'paid' => $r->type?->paid,
            'starts_on' => $r->starts_on->toDateString(), 'ends_on' => $r->ends_on->toDateString(), 'days' => $r->days, 'reason' => $r->reason,
            'status' => $r->status, 'decided_by' => $deciders[$r->decided_by ?? 0] ?? null, 'decision_note' => $r->decision_note,
            'own' => (int) Membership::withTrashed()->whereKey($r->membership_id)->value('user_id') === $viewer])->all());
    }
}
