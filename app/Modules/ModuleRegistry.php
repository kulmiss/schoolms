<?php

declare(strict_types=1);

namespace App\Modules;

use InvalidArgumentException;

/**
 * All installed modules, read from module.json files. Checked on load:
 * unique keys, known dependencies, no dependency loops.
 */
final class ModuleRegistry
{
    /** @var array<string, ModuleDefinition> */
    private array $modules = [];

    /**
     * @param  list<string>  $paths
     */
    public function __construct(array $paths)
    {
        foreach ($paths as $path) {
            foreach (glob(rtrim($path, '/').'/*/module.json') ?: [] as $file) {
                $module = ModuleDefinition::fromFile($file);

                if (isset($this->modules[$module->key])) {
                    throw new InvalidArgumentException("Module key [{$module->key}] is used twice.");
                }

                $this->modules[$module->key] = $module;
            }
        }

        ksort($this->modules);

        foreach ($this->modules as $module) {
            foreach ($module->dependsOn as $dependency) {
                if (! isset($this->modules[$dependency])) {
                    throw new InvalidArgumentException("Module [{$module->key}] needs [$dependency], which is not installed.");
                }
            }
        }

        foreach (array_keys($this->modules) as $key) {
            $this->assertNoLoop($key, []);
        }
    }

    /**
     * @return array<string, ModuleDefinition>
     */
    public function all(): array
    {
        return $this->modules;
    }

    public function has(string $key): bool
    {
        return isset($this->modules[$key]);
    }

    public function get(string $key): ModuleDefinition
    {
        return $this->modules[$key] ?? throw new InvalidArgumentException("Unknown module [$key].");
    }

    /**
     * School settings declared by all modules (key => default + rules).
     *
     * @return array<string, array{default: mixed, rules: list<string>}>
     */
    public function settings(): array
    {
        $all = [];

        foreach ($this->modules as $module) {
            $all += $module->settings;
        }

        return $all;
    }

    /**
     * @param  list<string>  $trail
     */
    private function assertNoLoop(string $key, array $trail): void
    {
        if (in_array($key, $trail, true)) {
            throw new InvalidArgumentException('Module dependency loop: '.implode(' -> ', [...$trail, $key]).'.');
        }

        foreach ($this->modules[$key]->dependsOn as $dependency) {
            $this->assertNoLoop($dependency, [...$trail, $key]);
        }
    }
}
