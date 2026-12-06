<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\School;
use App\Models\User;
use App\Platform\Impersonation;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Log in as" a school user (D162): the platform owner picks a person of a school.
 */
final class ViewAsController extends PlatformController
{
    public function __construct(
        private readonly CurrentSchool $context,
        private readonly Impersonation $impersonation,
    ) {}

    /** Active members of the school to choose from (never SchoolMS staff). */
    public function members(Request $request, School $school): JsonResponse
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($data['search'] ?? ''));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $rows = $this->context->runAs($school, fn () => Membership::query()
            ->with('user:id,ulid,name,email,username,platform_role')
            ->where('status', Membership::STATUS_ACTIVE)
            ->whereHas('user', fn ($q) => $q->whereNull('platform_role')
                ->when($search !== '', fn ($w) => $w->where(fn ($s) => $s->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('username', 'like', $like))))
            ->orderBy('id')->limit(50)->get());

        $roles = $this->context->runAs($school, fn () => MembershipRole::query()->with('role:id,name')
            ->whereIn('membership_id', $rows->pluck('id'))->get()->groupBy('membership_id'));

        return response()->json(['data' => $rows->map(fn (Membership $m): array => [
            'id' => $m->user->ulid ?? '',
            'name' => $m->user->name ?? '',
            'email' => $m->user?->email,
            'owner' => $m->user_id === $school->owner_id,
            'roles' => $roles->get($m->id, collect())->map(fn (MembershipRole $r): string => (string) $r->role?->name)->unique()->values(),
        ])->values()]);
    }

    public function start(Request $request, School $school): JsonResponse
    {
        $data = $request->validate([
            'user' => ['required', 'string', 'size:26'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $owner = $this->staff($request);
        $target = User::query()->where('ulid', strtolower($data['user']))->first() ?? abort(404);
        $problem = $this->impersonation->canViewAs($owner, $target, $school);

        if ($problem !== null) {
            abort(422, $problem);
        }

        $this->impersonation->start($request, $owner, $target, $school, trim($data['reason']));

        return response()->json(['ok' => true, 'minutes' => Impersonation::MINUTES]);
    }
}
