<?php

declare(strict_types=1);

namespace App\Settings;

use App\Models\Setting;
use App\Modules\ModuleRegistry;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

/**
 * Typed school settings with defaults. Values are stored only when changed.
 * Works on the CURRENT school (school scope applies).
 */
final class SchoolSettings
{
    /** Levels a school can teach (setup wizard). */
    public const LEVELS = ['kg', 'primary', 'secondary', 'tuition', 'language', 'computer', 'skills'];

    /** Student ID tokens: {CODE} school code, {YYYY} year, {YY}, {SEQ:n} running number with n digits. */
    public const ID_FORMAT_PATTERN = '/^(?:[A-Za-z0-9\-\/_.]|\{CODE\}|\{YYYY\}|\{YY\}|\{SEQ:[3-8]\})+$/';

    /** @var array<int, array<string, mixed>> school id => stored values */
    private array $cache = [];

    public function __construct(private readonly CurrentSchool $context) {}

    /**
     * @return array<string, array{default: mixed, rules: list<mixed>}>
     */
    public static function definitions(): array
    {
        return self::coreDefinitions() + app(ModuleRegistry::class)->settings();
    }

    /**
     * @return array<string, array{default: mixed, rules: list<mixed>}>
     */
    private static function coreDefinitions(): array
    {
        return [
            'school.levels' => ['default' => [], 'rules' => ['array', 'max:7']],
            'school.levels.*' => ['default' => null, 'rules' => ['string', 'in:'.implode(',', self::LEVELS)]],
            'security.require_two_factor_staff' => ['default' => false, 'rules' => ['boolean']],
            // 0 = off. Parents and students are never signed out for inactivity.
            'security.staff_idle_minutes' => ['default' => 0, 'rules' => ['integer', 'in:0,5,10,15,30,60,120,240,480']],
            'students.id_mode' => ['default' => 'auto', 'rules' => ['string', 'in:auto,manual']],
            'students.id_format' => ['default' => '{CODE}-{YYYY}-{SEQ:4}', 'rules' => ['string', 'max:40', 'regex:'.self::ID_FORMAT_PATTERN, 'regex:/\{SEQ:[3-8]\}/']],
            // Students younger than this get no login at all. null = everyone may have one.
            'students.login_min_age' => ['default' => null, 'rules' => ['nullable', 'integer', 'min:3', 'max:25']],
        ];
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_values(array_filter(array_keys(self::definitions()), fn (string $k): bool => ! str_ends_with($k, '.*')));
    }

    public function get(string $key): mixed
    {
        $this->assertKnown($key);
        $all = $this->stored();

        return array_key_exists($key, $all) ? $all[$key] : self::definitions()[$key]['default'];
    }

    public function bool(string $key): bool
    {
        return $this->get($key) === true;
    }

    public function int(string $key): int
    {
        $value = $this->get($key);

        return is_int($value) ? $value : 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $values = [];

        foreach (self::keys() as $key) {
            $values[$key] = $this->get($key);
        }

        return $values;
    }

    /**
     * Validates and saves several settings at once.
     *
     * @param  array<string, mixed>  $values
     */
    public function update(array $values): void
    {
        foreach (array_keys($values) as $key) {
            $this->assertKnown((string) $key);
        }

        $rules = [];

        foreach (self::definitions() as $key => $definition) {
            $base = str_ends_with($key, '.*') ? substr($key, 0, -2) : $key;

            if (array_key_exists($base, $values)) {
                $rules[$key] = $definition['rules'];
            }
        }

        // Setting keys contain dots, which Laravel validation reads as nesting: validate the nested form.
        $nested = Arr::undot($values);
        Validator::make($nested, $rules)->validate();

        foreach (self::keys() as $key) {
            if (array_key_exists($key, $values)) {
                Setting::query()->updateOrCreate(['key' => $key], ['value' => $this->normalize($key, $values[$key])]);
            }
        }

        unset($this->cache[$this->context->idOrFail()]);
    }

    private function normalize(string $key, mixed $value): mixed
    {
        return match ($key) {
            'security.require_two_factor_staff' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'security.staff_idle_minutes' => (int) $value,
            'students.login_min_age' => $value === null ? null : (int) $value,
            'school.levels' => array_values(array_unique(is_array($value) ? $value : [])),
            default => $value,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        $schoolId = $this->context->idOrFail();

        if (! isset($this->cache[$schoolId])) {
            $this->cache[$schoolId] = [];

            foreach (Setting::query()->get() as $setting) {
                $this->cache[$schoolId][$setting->key] = $setting->value;
            }
        }

        return $this->cache[$schoolId];
    }

    private function assertKnown(string $key): void
    {
        if (! in_array($key, self::keys(), true)) {
            throw new InvalidArgumentException("Unknown setting [$key].");
        }
    }
}
