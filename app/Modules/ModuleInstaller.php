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
 * Gives each module's default rights to a school's prebuilt roles, each right ONCE.
 * After that the school may change those roles freely; later runs never undo their changes.
 * A newer module version that adds a permission or a field gives only that new default.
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
     * @return list<string> keys of the modules installed now (first time only)
     */
    public function install(School $school, bool $quietly = false): array
    {
        $installed = $this->context->runAs($school, fn (): array => DB::transaction(function () use ($quietly): array {
            $rows = ModuleInstall::query()->get()->keyBy('module_key');
            $new = [];

            foreach ($this->modules->all() as $module) {
                $row = $rows->get($module->key);
                $all = self::entries($module);

                if ($row instanceof ModuleInstall) {
                    // Installed before. Rows from before "granted" existed count as having everything.
                    $missing = array_values(array_diff($all, $row->granted ?? $all));

                    if ($missing !== [] || $row->granted === null || $row->version !== $module->version) {
                        $this->activity->quietly(function () use ($module, $row, $missing, $all): void {
                            $this->giveDefaults($module, $missing);
                            $row->update(['version' => $module->version, 'granted' => array_values(array_unique([...($row->granted ?? $all), ...$missing]))]);
                        });
                    }

                    continue;
                }

                $apply = function () use ($module, $all): void {
                    $this->giveDefaults($module, $all);
                    ModuleInstall::query()->create(['module_key' => $module->key, 'version' => $module->version, 'granted' => $all]);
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

    /**
     * Every default right of a module, as "role|permission" and "role|field:key".
     *
     * @return list<string>
     */
    public static function entries(ModuleDefinition $module): array
    {
        $out = [];

        foreach ($module->roleDefaults as $role => $permissions) {
            foreach ($permissions as $permission) {
                $out[] = $role.'|'.$permission;
            }
        }

        foreach ($module->fieldDefaults as $role => $fields) {
            foreach (array_keys($fields) as $field) {
                $out[] = $role.'|field:'.$field;
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $entries  only these defaults are given
     */
    private function giveDefaults(ModuleDefinition $module, array $entries): void
    {
        if ($entries === []) {
            return;
        }

        $roleKeys = array_unique(array_map(fn (string $e): string => explode('|', $e, 2)[0], $entries));

        foreach (Role::query()->whereIn('key', $roleKeys)->get() as $role) {
            $key = (string) $role->key;
            $permissions = array_filter($module->roleDefaults[$key] ?? [], fn (string $p): bool => in_array($key.'|'.$p, $entries, true));
            $role->permissions = array_values(array_unique([...$role->permissions, ...$permissions]));

            $access = $role->field_access;

            foreach ($module->fieldDefaults[$key] ?? [] as $field => $level) {
                // Never overwrite what the school already chose for this field.
                if (in_array($key.'|field:'.$field, $entries, true)) {
                    $access[$field] ??= $level;
                }
            }

            $role->field_access = $access;
            $role->save();
        }
    }
}
