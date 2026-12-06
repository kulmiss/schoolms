<?php

declare(strict_types=1);

namespace App\Auth;

use App\Access\Access;
use App\Billing\Billing;
use App\Demo\LiveDemo;
use App\Features\Features;
use App\Http\Controllers\Api\V1\School\WhatsNewController;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Platform\Impersonation;
use App\Platform\Maintenance;
use App\Reports\ReportCatalog;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;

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
     * Modules and features that are ON for this school, and the menu items this person may open.
     *
     * @return array{modules: list<string>, menu: list<array{key: string, module: string, label: string, path: string, icon: string, group: string}>}
     */
    private static function modules(User $user, School $school): array
    {
        $features = app(Features::class);
        $access = app(Access::class);
        $keys = [];
        $menu = [];

        foreach ($features->enabledModules($school) as $module) {
            $keys[] = $module->key;

            foreach (array_keys($module->features) as $feature) {
                if ($features->enabled($module->featureKey($feature), $school)) {
                    $keys[] = $module->featureKey($feature);
                }
            }

            foreach ($module->menu as $item) {
                $featureOff = $item['feature'] !== null && ! $features->enabled($module->featureKey($item['feature']), $school);

                if (! $featureOff && ($item['permission'] === null || $access->can($user, $item['permission']))) {
                    $menu[] = [
                        'key' => $item['key'],
                        'module' => $module->key,
                        'label' => $item['label'],
                        'path' => $item['path'],
                        'icon' => $item['icon'],
                        'group' => $item['group'],
                    ];
                }
            }
        }

        // Ready-made reports: one menu item when the person may run at least one.
        if (app(ReportCatalog::class)->for($school, $user) !== []) {
            $menu[] = ['key' => 'reports', 'module' => 'core', 'label' => 'nav.reports', 'path' => '/reports', 'icon' => 'chart', 'group' => 'general'];
        }

        return ['modules' => $keys, 'menu' => $menu];
    }

    /**
     * @return array{ends_on: string|null, days_left: int|null, grace_days: int, read_only: bool}|null
     */
    private static function billing(School $school): ?array
    {
        $readOnly = $school->status === School::STATUS_READ_ONLY && $school->billing_lapsed_at !== null;

        if ($school->plan_ends_on === null && ! $readOnly) {
            return null;
        }

        $ends = $school->plan_ends_on === null ? null : CarbonImmutable::parse($school->plan_ends_on->toDateString());

        return [
            'ends_on' => $ends?->toDateString(),
            'days_left' => $ends === null ? null : (int) Billing::today($school)->diffInDays($ends, false),
            'grace_days' => Billing::GRACE_DAYS,
            'read_only' => $readOnly,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function for(User $user, ?School $current): array
    {
        $access = $current === null ? null : app(CurrentSchool::class)->runAs($current, fn (): array => self::access($user));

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
                // 0 = Sunday ... 6 = Saturday.
                'week_start' => $current->week_start,
                'weekend_days' => $current->weekend_days ?? [],
            ],
            'access' => $access,
            // Plan end for the owner's banner (brief: reminders, 7-day grace, read-only).
            // How many "What's new" posts this person has not seen yet.
            'whats_new' => $current === null ? 0 : app(CurrentSchool::class)->runAs($current, fn (): int => WhatsNewController::unread($user, app(Access::class))),
            // Maintenance banner (D171): message and end time, null when off.
            'maintenance' => $current === null || $user->platform_role !== null ? null : app(Maintenance::class)->forSchool($current),
            // "Viewing as" banner (D162): who, where, until when. Null when not viewing as someone.
            'view_as' => request()->attributes->get(Impersonation::INFO_ATTRIBUTE),
            'live_demo' => LiveDemo::banner(),
            // Help (Phase 9): our WhatsApp and email, when set.
            'support' => ['whatsapp' => (string) config('schoolms.support.whatsapp'), 'email' => (string) config('schoolms.support.email')],
            'billing' => $current !== null && $access !== null && $access['is_owner'] ? self::billing($current) : null,
            ...($current === null ? ['modules' => [], 'menu' => []] : app(CurrentSchool::class)->runAs($current, fn (): array => self::modules($user, $current))),
        ];
    }
}
