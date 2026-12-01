<?php

declare(strict_types=1);

namespace App\Auth;

use App\Access\Access;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Tenancy\CurrentSchool;

/**
 * What the app gets about the signed-in person.
 */
final class MePayload
{
    /**
     * @return array{is_owner: bool, roles: list<string>, permissions: list<string>, fields: array<string, string>}
     */
    private static function access(User $user): array
    {
        $access = app(Access::class);

        return [
            'is_owner' => $access->isOwner($user),
            'roles' => $access->roleKeys($user),
            'permissions' => $access->permissions($user),
            'fields' => $access->fields($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function for(User $user, ?School $current): array
    {
        return [
            'user' => [
                'id' => $user->ulid,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'username' => $user->username,
                'locale' => $user->locale,
                'two_factor_enabled' => $user->hasTwoFactor(),
                'is_platform_staff' => $user->platform_role !== null,
                'platform_role' => $user->platform_role,
            ],
            'schools' => $user->activeMemberships()
                ->filter(fn (Membership $m): bool => $m->school !== null)
                ->map(fn (Membership $m): array => [
                    'id' => $m->school?->ulid,
                    'name' => $m->school?->name,
                    'code' => $m->school?->code,
                ])
                ->values()
                ->all(),
            'current_school' => $current?->ulid,
            // How the app shows dates, times and money in the chosen school.
            'school' => $current === null ? null : [
                'timezone' => $current->timezone,
                'calendar' => $current->calendar,
                'date_format' => $current->date_format,
                'currency' => $current->currency,
                'status' => $current->status,
            ],
            'access' => $current === null ? null : app(CurrentSchool::class)->runAs($current, fn (): array => self::access($user)),
        ];
    }
}
