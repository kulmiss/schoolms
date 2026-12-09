<?php

declare(strict_types=1);

namespace App\Access;

use App\Modules\ModuleRegistry;

/**
 * Every permission and every protected field in the app: core + modules.
 */
final class Catalog
{
    /**
     * Core permissions. Modules add their own in module.json ("permissions").
     *
     * @var array<string, string> key => label (translation key)
     */
    public const CORE_PERMISSIONS = [
        'school.settings.manage' => 'permissions.school_settings_manage',
        'branches.manage' => 'permissions.branches_manage',
        'roles.manage' => 'permissions.roles_manage',
        'members.view' => 'permissions.members_view',
        'members.manage' => 'permissions.members_manage',
        'members.invite' => 'permissions.members_invite',
        'members.unlock_pin' => 'permissions.members_unlock_pin',
        'members.security_alerts' => 'permissions.members_security_alerts',
        'activity.view' => 'permissions.activity_view',
        'recycle.view' => 'permissions.recycle_view',
        'recycle.restore' => 'permissions.recycle_restore',
    ];

    /**
     * Core protected fields. Modules add their own in module.json ("fields").
     *
     * @var array<string, string> key => label (translation key)
     */
    public const CORE_FIELDS = [
        'member.contact' => 'fields.member_contact',
    ];

    public function __construct(private readonly ModuleRegistry $modules) {}

    /**
     * @return array<string, string>
     */
    public function permissions(): array
    {
        $all = self::CORE_PERMISSIONS;

        foreach ($this->modules->all() as $module) {
            $all += $module->permissions;
        }

        ksort($all);

        return $all;
    }

    /**
     * @return array<string, string>
     */
    public function fields(): array
    {
        $all = self::CORE_FIELDS;

        foreach ($this->modules->all() as $module) {
            $all += $module->fields;
        }

        ksort($all);

        return $all;
    }

    public function hasPermission(string $key): bool
    {
        return array_key_exists($key, $this->permissions());
    }

    public function hasField(string $key): bool
    {
        return array_key_exists($key, $this->fields());
    }
}
