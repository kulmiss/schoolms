<?php

declare(strict_types=1);

namespace App\Auth;

use App\Models\Membership;
use App\Models\School;
use App\Models\User;

/**
 * What the app gets about the signed-in person.
 */
final class MePayload
{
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
        ];
    }
}
