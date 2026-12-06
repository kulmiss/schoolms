<?php

declare(strict_types=1);

namespace App\Platform;

/**
 * Roles of SchoolMS staff (not school staff). Stored in users.platform_role.
 */
enum PlatformRole: string
{
    case Owner = 'owner';
    case Support = 'support';
    case Billing = 'billing';

    /**
     * What each role may do in Super Admin.
     *
     * @return list<string>
     */
    public function abilities(): array
    {
        return match ($this) {
            self::Owner => ['overview', 'schools.view', 'schools.plan', 'schools.status', 'schools.credits', 'billing.manage', 'plans.manage', 'features.manage', 'audit.view', 'staff.manage', 'view_as', 'maintenance.manage', 'posts.manage', 'feedback.view'],
            self::Support => ['overview', 'schools.view', 'feedback.view'],
            self::Billing => ['overview', 'schools.view', 'schools.plan', 'schools.credits', 'billing.manage'],
        };
    }

    public function can(string $ability): bool
    {
        return in_array($ability, $this->abilities(), true);
    }
}
