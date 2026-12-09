<?php

declare(strict_types=1);

namespace App\Modules;

use App\Access\DefaultRoles;
use InvalidArgumentException;

/**
 * What a module says about itself in its module.json file.
 */
final readonly class ModuleDefinition
{
    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{1,39}$/';

    /**
     * @param  list<string>  $dependsOn
     * @param  list<string>  $defaultPlans
     * @param  array<string, list<string>>  $features  feature key => default plans
     * @param  list<array{key: string, label: string, path: string, icon: string, permission: string|null, group: string, feature: string|null}>  $menu  feature: shown only while that feature of the module is ON
     * @param  array<string, string>  $permissions  permission key => label
     * @param  array<string, string>  $fields  protected field key => label
     * @param  bool  $core  core modules are always on (their features can still be switched)
     * @param  array<string, list<string>>  $roleDefaults  prebuilt role key => this module's permissions it gets
     * @param  array<string, array<string, string>>  $fieldDefaults  prebuilt role key => field => hidden|view|edit
     * @param  array<string, array{default: mixed, rules: list<string>}>  $settings  school setting key => default + validation rules
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $version,
        public string $path,
        public ?string $provider,
        public array $dependsOn,
        public array $defaultPlans,
        public array $features,
        public array $menu,
        public array $permissions = [],
        public array $fields = [],
        public bool $core = false,
        public array $roleDefaults = [],
        public array $fieldDefaults = [],
        public array $settings = [],
    ) {}

    public static function fromFile(string $file): self
    {
        $json = file_get_contents($file);
        $data = $json === false ? null : json_decode($json, true);

        if (! is_array($data)) {
            throw new InvalidArgumentException("Invalid JSON in [$file].");
        }

        $key = self::string($data, 'key', $file);

        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new InvalidArgumentException("Module key [$key] in [$file] must be lowercase letters, numbers or _ (2-40 chars).");
        }

        $features = [];

        foreach (self::list($data, 'features', $file) as $feature) {
            if (! is_array($feature) || ! is_string($feature['key'] ?? null) || preg_match(self::KEY_PATTERN, $feature['key']) !== 1) {
                throw new InvalidArgumentException("Every feature in [$file] needs a valid key.");
            }

            if (isset($features[$feature['key']])) {
                throw new InvalidArgumentException("Feature [{$feature['key']}] is listed twice in [$file].");
            }

            $features[$feature['key']] = self::strings($feature['default_plans'] ?? null, $file);
        }

        $menu = [];

        foreach (self::list($data, 'menu', $file) as $item) {
            if (! is_array($item)) {
                throw new InvalidArgumentException("Every menu item in [$file] must be an object.");
            }

            $menu[] = [
                'key' => self::string($item, 'key', $file),
                'label' => self::string($item, 'label', $file),
                'path' => self::string($item, 'path', $file),
                'icon' => self::string($item, 'icon', $file),
                'permission' => isset($item['permission']) ? self::string($item, 'permission', $file) : null,
                'group' => isset($item['group']) ? self::string($item, 'group', $file) : 'school',
                'feature' => isset($item['feature']) ? self::string($item, 'feature', $file) : null,
            ];

            $feature = $menu[array_key_last($menu)]['feature'];

            if ($feature !== null && ! isset($features[$feature])) {
                throw new InvalidArgumentException("Menu item [{$item['key']}] in [$file] needs feature [$feature], which this module does not have.");
            }
        }

        $permissions = self::labelled($data, 'permissions', $key, $file);
        $fields = self::labelled($data, 'fields', $key, $file);

        $roleDefaults = [];

        foreach (self::map($data, 'role_defaults', $file) as $role => $granted) {
            self::assertPrebuiltRole($role, $file);
            $list = self::strings($granted, $file);

            foreach ($list as $permission) {
                if (! isset($permissions[$permission])) {
                    throw new InvalidArgumentException("[$permission] in role_defaults of [$file] is not a permission of this module.");
                }
            }

            $roleDefaults[$role] = $list;
        }

        $fieldDefaults = [];

        foreach (self::map($data, 'field_defaults', $file) as $role => $levels) {
            self::assertPrebuiltRole($role, $file);

            if (! is_array($levels)) {
                throw new InvalidArgumentException("field_defaults.$role in [$file] must be an object.");
            }

            foreach ($levels as $field => $level) {
                if (! isset($fields[$field]) || ! in_array($level, ['hidden', 'view', 'edit'], true)) {
                    throw new InvalidArgumentException("field_defaults.$role.$field in [$file] is not a field of this module with hidden|view|edit.");
                }

                $fieldDefaults[$role][(string) $field] = $level;
            }
        }

        $settings = [];

        foreach (self::map($data, 'settings', $file) as $settingKey => $setting) {
            $settingKey = (string) $settingKey;

            if (preg_match('/^'.preg_quote($key, '/').'\.[a-z0-9_.]{2,60}$/', $settingKey) !== 1 || str_ends_with($settingKey, '.')) {
                throw new InvalidArgumentException("Setting [$settingKey] in [$file] must start with \"$key.\".");
            }

            if (! is_array($setting) || ! array_key_exists('default', $setting) || ! is_array($setting['rules'] ?? null) || $setting['rules'] === []) {
                throw new InvalidArgumentException("Setting [$settingKey] in [$file] needs a default and a list of rules.");
            }

            $settings[$settingKey] = ['default' => $setting['default'], 'rules' => self::strings($setting['rules'], $file)];
        }

        $core = $data['core'] ?? false;

        if (! is_bool($core)) {
            throw new InvalidArgumentException("[core] in [$file] must be true or false.");
        }

        $provider = $data['provider'] ?? null;

        if ($provider !== null && ! is_string($provider)) {
            throw new InvalidArgumentException("[provider] in [$file] must be a class name.");
        }

        return new self(
            key: $key,
            name: self::string($data, 'name', $file),
            version: self::string($data, 'version', $file),
            path: dirname($file),
            provider: $provider,
            dependsOn: self::strings($data['depends_on'] ?? [], $file),
            defaultPlans: self::strings($data['default_plans'] ?? null, $file),
            features: $features,
            menu: $menu,
            permissions: $permissions,
            fields: $fields,
            core: $core,
            roleDefaults: $roleDefaults,
            fieldDefaults: $fieldDefaults,
            settings: $settings,
        );
    }

    public function featureKey(string $feature): string
    {
        return $this->key.'.'.$feature;
    }

    /**
     * Reads [{key, label}] items. Keys must start with "<module>." so modules never clash.
     *
     * @param  array<mixed>  $data
     * @return array<string, string>
     */
    private static function labelled(array $data, string $field, string $module, string $file): array
    {
        $items = [];

        foreach (self::list($data, $field, $file) as $item) {
            if (! is_array($item)) {
                throw new InvalidArgumentException("Every item in [$field] of [$file] must be an object.");
            }

            $itemKey = self::string($item, 'key', $file);

            if (preg_match('/^'.preg_quote($module, '/').'\.[a-z0-9_.]{2,60}$/', $itemKey) !== 1) {
                throw new InvalidArgumentException("[$itemKey] in [$file] must start with \"$module.\".");
            }

            if (isset($items[$itemKey])) {
                throw new InvalidArgumentException("[$itemKey] is listed twice in [$file].");
            }

            $items[$itemKey] = self::string($item, 'label', $file);
        }

        return $items;
    }

    /**
     * Reads an object field ({"key": value}); missing = empty.
     *
     * @param  array<mixed>  $data
     * @return array<string, mixed>
     */
    private static function map(array $data, string $field, string $file): array
    {
        $value = $data[$field] ?? [];

        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new InvalidArgumentException("[$field] in [$file] must be an object.");
        }

        $out = [];

        foreach ($value as $k => $v) {
            $out[(string) $k] = $v;
        }

        return $out;
    }

    /** The owner already has everything; module defaults are for the other prebuilt roles. */
    private static function assertPrebuiltRole(string $role, string $file): void
    {
        if ($role === DefaultRoles::OWNER || ! array_key_exists($role, DefaultRoles::definitions())) {
            throw new InvalidArgumentException("[$role] in [$file] is not a prebuilt role (owner is not allowed: it has everything).");
        }
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function string(array $data, string $field, string $file): string
    {
        $value = $data[$field] ?? null;

        if (! is_string($value) || $value === '') {
            throw new InvalidArgumentException("[$field] is missing in [$file].");
        }

        return $value;
    }

    /**
     * @param  array<mixed>  $data
     * @return list<mixed>
     */
    private static function list(array $data, string $field, string $file): array
    {
        $value = $data[$field] ?? [];

        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvalidArgumentException("[$field] in [$file] must be a list.");
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $value, string $file): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new InvalidArgumentException("A list of names is missing or wrong in [$file].");
        }

        $names = [];

        foreach ($value as $item) {
            if (! is_string($item) || $item === '') {
                throw new InvalidArgumentException("Lists in [$file] may only hold names.");
            }

            $names[] = $item;
        }

        return $names;
    }
}
