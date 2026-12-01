<?php

declare(strict_types=1);

namespace App\Modules;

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
     * @param  list<array{key: string, label: string, path: string, icon: string, permission: string|null}>  $menu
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
            ];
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
        );
    }

    public function featureKey(string $feature): string
    {
        return $this->key.'.'.$feature;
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
