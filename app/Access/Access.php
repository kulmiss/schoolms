<?php

declare(strict_types=1);

namespace App\Access;

use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\Role;
use App\Models\User;
use App\Tenancy\CurrentSchool;

/**
 * Answers "may this person do X / see field Y in the current school?".
 *
 * - The school owner (schools.owner_id) may do everything.
 * - Without a branch, a permission counts only from roles given for ALL branches.
 * - With a branch, roles for all branches or for that branch count.
 */
final class Access
{
    /** @var array<string, array{membership: Membership|null, assignments: list<MembershipRole>}> */
    private array $memo = [];

    public function __construct(
        private readonly CurrentSchool $context,
        private readonly Catalog $catalog,
    ) {}

    public function isOwner(User $user): bool
    {
        $school = $this->context->get();

        return $school !== null && $school->owner_id === $user->id && $this->membership($user) !== null;
    }

    public function membership(User $user): ?Membership
    {
        return $this->load($user)['membership'];
    }

    public function can(User $user, string $permission, ?int $branchId = null): bool
    {
        if (! $this->catalog->hasPermission($permission) || $this->membership($user) === null) {
            return false;
        }

        if ($this->isOwner($user)) {
            return true;
        }

        foreach ($this->load($user)['assignments'] as $assignment) {
            $branchOk = $assignment->branch_id === null || ($branchId !== null && $assignment->branch_id === $branchId);

            if ($branchOk && in_array($permission, $assignment->role->permissions ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Branches where the person has this permission: null = all branches, [] = none.
     *
     * @return list<int>|null
     */
    public function branchesFor(User $user, string $permission): ?array
    {
        if ($this->can($user, $permission)) {
            return null;
        }

        $branches = [];

        foreach ($this->load($user)['assignments'] as $assignment) {
            if ($assignment->branch_id !== null && in_array($permission, $assignment->role->permissions ?? [], true)) {
                $branches[] = $assignment->branch_id;
            }
        }

        $branches = array_values(array_unique($branches));
        sort($branches);

        return $branches;
    }

    public function field(User $user, string $field): FieldAccess
    {
        if (! $this->catalog->hasField($field) || $this->membership($user) === null) {
            return FieldAccess::Hidden;
        }

        if ($this->isOwner($user)) {
            return FieldAccess::Edit;
        }

        $levels = [];

        foreach ($this->load($user)['assignments'] as $assignment) {
            $value = $assignment->role->field_access[$field] ?? null;
            $levels[] = is_string($value) ? (FieldAccess::tryFrom($value) ?? FieldAccess::Hidden) : FieldAccess::Hidden;
        }

        return FieldAccess::strongest(...$levels);
    }

    /**
     * @return list<string>
     */
    public function permissions(User $user): array
    {
        return array_values(array_filter(
            array_keys($this->catalog->permissions()),
            fn (string $permission): bool => $this->can($user, $permission),
        ));
    }

    /**
     * @return array<string, string> field => hidden|view|edit
     */
    public function fields(User $user): array
    {
        $map = [];

        foreach (array_keys($this->catalog->fields()) as $field) {
            $map[$field] = $this->field($user, $field)->value;
        }

        return $map;
    }

    /**
     * @return list<string>
     */
    public function roleKeys(User $user): array
    {
        $keys = [];

        foreach ($this->load($user)['assignments'] as $assignment) {
            if ($assignment->role?->key !== null) {
                $keys[] = $assignment->role->key;
            }
        }

        if ($this->isOwner($user)) {
            $keys[] = DefaultRoles::OWNER;
        }

        $keys = array_values(array_unique($keys));
        sort($keys);

        return $keys;
    }

    public function isStaff(User $user): bool
    {
        return array_intersect($this->roleKeys($user), DefaultRoles::STAFF) !== []
            || $this->hasCustomRole($user);
    }

    /**
     * People of the current school who hold a right (any branch), the owner included.
     *
     * @return list<int> user ids
     */
    public function holders(string $permission): array
    {
        $school = $this->context->get();

        if ($school === null || ! $this->catalog->hasPermission($permission)) {
            return [];
        }

        $roles = Role::query()->get(['id', 'permissions'])
            ->filter(fn (Role $role): bool => in_array($permission, $role->permissions ?? [], true))->pluck('id');
        $memberships = MembershipRole::query()->whereIn('role_id', $roles)->select('membership_id');

        $users = Membership::query()->where('status', Membership::STATUS_ACTIVE)
            ->where(fn ($q) => $q->whereIn('id', $memberships)->orWhere('user_id', $school->owner_id))
            ->orderBy('user_id')->pluck('user_id')->map(fn ($id): int => (int) $id)->all();

        return array_values(array_unique($users));
    }

    public function flush(): void
    {
        $this->memo = [];
    }

    private function hasCustomRole(User $user): bool
    {
        foreach ($this->load($user)['assignments'] as $assignment) {
            if ($assignment->role !== null && $assignment->role->key === null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{membership: Membership|null, assignments: list<MembershipRole>}
     */
    private function load(User $user): array
    {
        $schoolId = $this->context->id();

        if ($schoolId === null) {
            return ['membership' => null, 'assignments' => []];
        }

        $key = $schoolId.':'.$user->id;

        if (! isset($this->memo[$key])) {
            $membership = Membership::query()
                ->where('user_id', $user->id)
                ->where('status', Membership::STATUS_ACTIVE)
                ->first();

            $assignments = $membership === null ? [] : MembershipRole::query()
                ->with('role')
                ->where('membership_id', $membership->id)
                ->whereHas('role')
                ->get()
                ->all();

            $this->memo[$key] = ['membership' => $membership, 'assignments' => array_values($assignments)];
        }

        return $this->memo[$key];
    }
}
