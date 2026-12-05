<?php

declare(strict_types=1);

namespace App\Access;

/**
 * The 8 prebuilt roles every school gets. Schools can change their permissions
 * (except the owner) and add custom roles.
 */
final class DefaultRoles
{
    public const OWNER = 'owner';

    public const PRINCIPAL = 'principal';

    public const VICE_PRINCIPAL = 'vice_principal';

    public const REGISTRAR = 'registrar';

    public const ACCOUNTANT = 'accountant';

    public const TEACHER = 'teacher';

    public const PARENT = 'parent';

    public const STUDENT = 'student';

    /** Roles that count as "staff" (2-step can be required, auto sign-out applies). */
    public const STAFF = [self::OWNER, self::PRINCIPAL, self::VICE_PRINCIPAL, self::REGISTRAR, self::ACCOUNTANT, self::TEACHER];

    /**
     * @return array<string, array{name: string, permissions: list<string>, fields: array<string, string>}>
     */
    public static function definitions(): array
    {
        $staffContact = ['member.contact' => FieldAccess::View->value];

        return [
            self::OWNER => [
                'name' => 'roles.owner',
                'permissions' => ['*'],
                'fields' => ['*' => FieldAccess::Edit->value],
            ],
            self::PRINCIPAL => [
                'name' => 'roles.principal',
                'permissions' => [
                    'school.settings.manage', 'members.view', 'members.manage', 'members.invite',
                    'members.unlock_pin', 'members.security_alerts', 'activity.view', 'recycle.view', 'recycle.restore',
                ],
                'fields' => $staffContact,
            ],
            self::VICE_PRINCIPAL => [
                'name' => 'roles.vice_principal',
                'permissions' => ['members.view', 'members.unlock_pin', 'members.security_alerts', 'recycle.view'],
                'fields' => $staffContact,
            ],
            self::REGISTRAR => [
                'name' => 'roles.registrar',
                'permissions' => ['members.view', 'members.invite', 'members.unlock_pin', 'recycle.view', 'recycle.restore'],
                'fields' => $staffContact,
            ],
            self::ACCOUNTANT => [
                'name' => 'roles.accountant',
                'permissions' => ['members.view'],
                'fields' => $staffContact,
            ],
            self::TEACHER => ['name' => 'roles.teacher', 'permissions' => ['members.unlock_pin'], 'fields' => []],
            self::PARENT => ['name' => 'roles.parent', 'permissions' => [], 'fields' => []],
            self::STUDENT => ['name' => 'roles.student', 'permissions' => [], 'fields' => []],
        ];
    }
}
