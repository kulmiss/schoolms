<?php

declare(strict_types=1);

namespace App\Modules;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Models\ModuleInstall;
use App\Models\Role;
use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;

/**
 * Gives each module's default rights to a school's prebuilt roles, ONCE per module.
 * After that the school may change those roles freely; later runs never undo their changes.
 *
 * Runs for every new school, and on deploy for existing schools (php artisan modules:install).
 */
final class ModuleInstaller
{
    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly CurrentSchool $context,
        private readonly ActivityLog $activity,
        private readonly Access $access,
    ) {}

    /**
     * @return list<string> keys of the modules installed now
     */
    public function install(School $school, bool $quietly = false): array
    {
        $installed = $this->context->runAs($school, fn (): array => DB::transaction(function () use ($quietly): array {
            $done = ModuleInstall::query()->pluck('module_key')->all();
            $new = [];

            foreach ($this->modules->all() as $module) {
                if (in_array($module->key, $done, true)) {
                    continue;
                }

                $apply = function () use ($module): void {
                    $this->giveDefaults($module);
                    ModuleInstall::query()->create(['module_key' => $module->key, 'version' => $module->version]);
                };

                // New schools: covered by the "school created" row. Existing schools: one row per module.
                $this->activity->quietly($apply);

                if (! $quietly) {
                    $this->activity->record('module.installed', ['type' => 'module', 'id' => $module->key, 'label' => $module->name]);
                }

                $new[] = $module->key;
            }

            return $new;
        }));

        $this->access->flush();

        return $installed;
    }

    private function giveDefaults(ModuleDefinition $module): void
    {
        $roleKeys = array_unique([...array_keys($module->roleDefaults), ...array_keys($module->fieldDefaults)]);

        foreach (Role::query()->whereIn('key', $roleKeys)->get() as $role) {
            $key = (string) $role->key;
            $role->permissions = array_values(array_unique([...$role->permissions, ...($module->roleDefaults[$key] ?? [])]));

            $access = $role->field_access;

            foreach ($module->fieldDefaults[$key] ?? [] as $field => $level) {
                // Never overwrite what the school already chose for this field.
                $access[$field] ??= $level;
            }

            $role->field_access = $access;
            $role->save();
        }
    }
}
