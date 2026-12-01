<?php

declare(strict_types=1);

namespace App\Access;

use App\Models\Branch;
use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final class RoleManager
{
    public function __construct(
        private readonly CurrentSchool $context,
        private readonly Access $access,
    ) {}

    /**
     * Creates the 8 prebuilt roles for a new school. Safe to run twice.
     */
    public function installDefaults(School $school): void
    {
        $this->context->runAs($school, function (): void {
            foreach (DefaultRoles::definitions() as $key => $definition) {
                Role::query()->firstOrCreate(['key' => $key], [
                    'name' => $definition['name'],
                    'is_system' => true,
                    'permissions' => $definition['permissions'],
                    'field_access' => $definition['fields'],
                ]);
            }
        });
    }

    public function roleByKey(string $key): ?Role
    {
        return Role::query()->where('key', $key)->first();
    }

    /**
     * Replace a member's roles in the CURRENT school.
     *
     * Rules: nobody can give or take the owner role here; a non-owner can only give
     * roles whose permissions they have themselves (no climbing above your own level).
     *
     * @param  list<array{role: Role, branch: Branch|null}>  $assignments
     *
     * @throws AuthorizationException
     */
    public function setRoles(Membership $membership, array $assignments, User $actor): void
    {
        $school = $this->context->get();

        if ($school !== null && $membership->user_id === $school->owner_id) {
            throw new AuthorizationException(__("The owner's roles cannot be changed."));
        }

        $actorIsOwner = $this->access->isOwner($actor);
        $actorPermissions = $this->access->permissions($actor);

        foreach ($assignments as $assignment) {
            $role = $assignment['role'];

            if ($role->key === DefaultRoles::OWNER) {
                throw new AuthorizationException(__('The owner role cannot be given here.'));
            }

            if (! $actorIsOwner && array_diff($role->permissions, $actorPermissions) !== []) {
                throw new AuthorizationException(__('You cannot give a role with more rights than you have.'));
            }
        }

        $current = MembershipRole::query()->with('role')->where('membership_id', $membership->id)->get();

        if (! $actorIsOwner) {
            foreach ($current as $existing) {
                if ($existing->role !== null && array_diff($existing->role->permissions, $actorPermissions) !== []) {
                    throw new AuthorizationException(__('You cannot remove a role with more rights than you have.'));
                }
            }
        }

        DB::transaction(function () use ($membership, $assignments): void {
            MembershipRole::query()->where('membership_id', $membership->id)->delete();
            $seen = [];

            foreach ($assignments as $assignment) {
                $pair = $assignment['role']->id.':'.($assignment['branch']->id ?? 'all');

                if (isset($seen[$pair])) {
                    continue;
                }

                $seen[$pair] = true;
                MembershipRole::query()->create([
                    'membership_id' => $membership->id,
                    'role_id' => $assignment['role']->id,
                    'branch_id' => $assignment['branch']?->id,
                ]);
            }
        });

        $this->access->flush();
    }

    /**
     * Adds one role (all branches) if the member does not have it yet. Used by invitations.
     */
    public function give(Membership $membership, Role $role): void
    {
        MembershipRole::query()->firstOrCreate([
            'membership_id' => $membership->id,
            'role_id' => $role->id,
            'branch_id' => null,
        ]);

        $this->access->flush();
    }
}
