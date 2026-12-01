<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Access\Access;
use App\Access\DefaultRoles;
use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Closure;

trait InteractsWithSchools
{
    protected function context(): CurrentSchool
    {
        return app(CurrentSchool::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeSchool(array $attributes = []): School
    {
        return School::factory()->create($attributes);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    protected function inSchool(School $school, Closure $callback): mixed
    {
        return $this->context()->runAs($school, $callback);
    }

    /**
     * A member of the school with one prebuilt role (all branches, or one branch).
     */
    protected function withRole(School $school, string $roleKey, ?User $user = null, ?int $branchId = null): User
    {
        $user = $this->memberOf($school, $user);

        if ($roleKey === DefaultRoles::OWNER) {
            $school->forceFill(['owner_id' => $user->id])->save();
            $this->context()->get()?->refresh();
        }

        $this->inSchool($school, function () use ($user, $roleKey, $branchId): void {
            $membership = Membership::query()->where('user_id', $user->id)->firstOrFail();
            MembershipRole::query()->create([
                'membership_id' => $membership->id,
                'role_id' => Role::query()->where('key', $roleKey)->value('id'),
                'branch_id' => $branchId,
            ]);
        });
        app(Access::class)->flush();

        return $user;
    }

    protected function memberOf(School $school, ?User $user = null, string $status = Membership::STATUS_ACTIVE): User
    {
        $user ??= User::factory()->create();

        $this->inSchool($school, fn () => Membership::factory()->create([
            'user_id' => $user->id,
            'status' => $status,
        ]));

        return $user;
    }
}
