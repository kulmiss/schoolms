<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Access\Access;
use App\Access\DefaultRoles;
use App\Access\RoleManager;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\Role;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

final class MemberController extends Controller
{
    public function __construct(
        private readonly Access $access,
        private readonly CurrentSchool $context,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->currentUser($request);
        $showContact = $this->access->field($actor, 'member.contact')->canView();
        $search = trim((string) $request->query('search', ''));

        $page = Membership::query()
            ->with(['user', 'roleAssignments.role', 'roleAssignments.branch'])
            ->when($search !== '', fn ($q) => $q->whereHas('user', fn ($u) => $u
                ->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('username', 'like', addcslashes(mb_strtolower($search), '%_\\').'%')))
            // ?staff=1: people with a staff role or a custom role (same rule as Access::isStaff).
            ->when($request->boolean('staff'), fn ($q) => $q
                ->where('status', Membership::STATUS_ACTIVE)
                ->whereHas('roleAssignments.role', fn ($r) => $r->whereIn('key', DefaultRoles::STAFF)->orWhereNull('key')))
            ->orderBy('id')
            ->paginate(min(200, max(1, $request->integer('per_page', 50))));

        $ownerId = $this->context->get()?->owner_id;

        return response()->json([
            'data' => $page->getCollection()->map(fn (Membership $m): array => [
                'id' => $m->ulid,
                'name' => $m->user?->name,
                'username' => $m->user?->username,
                'email' => $showContact ? $m->user?->email : null,
                'phone' => $showContact ? $m->user?->phone : null,
                'status' => $m->status,
                'is_owner' => $m->user_id === $ownerId,
                'roles' => $m->roleAssignments->map(fn (MembershipRole $a): array => [
                    'role' => $a->role?->ulid,
                    'name' => $a->role === null ? null : ($a->role->is_system ? __($a->role->name) : $a->role->name),
                    'branch' => $a->branch?->ulid,
                ])->values()->all(),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function updateStatus(Request $request, Membership $membership): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in([Membership::STATUS_ACTIVE, Membership::STATUS_SUSPENDED])]]);
        $actor = $this->currentUser($request);

        if ($membership->user_id === $this->context->get()?->owner_id) {
            abort(403, __('The owner cannot be suspended.'));
        }

        if ($membership->user_id === $actor->id) {
            abort(403, __('You cannot change your own status.'));
        }

        $membership->forceFill(['status' => $data['status']])->save();
        $this->access->flush();

        return response()->json(['id' => $membership->ulid, 'status' => $membership->status]);
    }

    public function setRoles(Request $request, Membership $membership, RoleManager $roles): JsonResponse
    {
        $request->validate([
            'roles' => ['present', 'array', 'max:20'],
            'roles.*.role' => ['required', 'string'],
            'roles.*.branch' => ['nullable', 'string'],
        ]);

        $assignments = [];

        foreach ((array) $request->input('roles', []) as $item) {
            $role = Role::query()->where('ulid', data_get($item, 'role'))->first();
            $branchId = data_get($item, 'branch');
            $branch = $branchId === null ? null : Branch::query()->where('ulid', $branchId)->first();

            if ($role === null || ($branchId !== null && $branch === null)) {
                abort(422, __('Unknown role or branch.'));
            }

            $assignments[] = ['role' => $role, 'branch' => $branch];
        }

        $roles->setRoles($membership, $assignments, $this->currentUser($request));

        return response()->json(['ok' => true]);
    }

    /**
     * Unlock a student's PIN after too many wrong tries (D17).
     */
    public function unlockPin(Membership $membership): JsonResponse
    {
        $user = $membership->user;

        if (! $user instanceof User || $user->username === null) {
            abort(422, __('This person does not sign in with a PIN.'));
        }

        RateLimiter::clear(SessionController::pinThrottleKey($user->username));

        return response()->json(['ok' => true]);
    }
}
