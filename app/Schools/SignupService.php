<?php

declare(strict_types=1);

namespace App\Schools;

use App\Access\DefaultRoles;
use App\Access\RoleManager;
use App\Activity\ActivityLog;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;

/**
 * A school signs itself up: owner account + school (Free plan) + main branch + owner role.
 */
final class SignupService
{
    public function __construct(
        private readonly CurrentSchool $context,
        private readonly RoleManager $roles,
        private readonly SchoolCodes $codes,
        private readonly ActivityLog $activity,
    ) {}

    /**
     * @param  array{school_name: string, country: string, currency: string, timezone: string, calendar: string}  $school
     */
    public function register(User $owner, array $school): School
    {
        // Everything in the new school's log is done by its owner, who is not signed in yet.
        return $this->activity->as($owner, fn (): School => DB::transaction(function () use ($owner, $school): School {
            $created = School::query()->create([
                'name' => $school['school_name'],
                'code' => $this->codes->forName($school['school_name']),
                'owner_id' => $owner->id,
                'plan_id' => Plan::query()->where('key', Plan::FREE)->value('id'),
                'country' => $school['country'],
                'currency' => $school['currency'],
                'timezone' => $school['timezone'],
                'calendar' => $school['calendar'],
                'locale' => 'en',
                'week_start' => 1,
                // Saturday + Sunday by default; the setup wizard lets the school change it.
                'weekend_days' => [0, 6],
                'status' => School::STATUS_ACTIVE,
            ]);

            $this->context->runAs($created, function () use ($owner): void {
                Branch::query()->create(['name' => 'Main', 'code' => 'MAIN', 'is_main' => true]);
                $membership = Membership::query()->create(['user_id' => $owner->id, 'status' => Membership::STATUS_ACTIVE]);
                $role = $this->roles->roleByKey(DefaultRoles::OWNER);

                if ($role !== null) {
                    $this->roles->give($membership, $role);
                }
            });

            return $created;
        }));
    }
}
