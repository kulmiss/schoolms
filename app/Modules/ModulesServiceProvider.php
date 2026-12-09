<?php

declare(strict_types=1);

namespace App\Modules;

use App\Features\Features;
use Illuminate\Support\ServiceProvider;

/**
 * Finds the modules and registers each module's own service provider.
 * Adding a module never needs a change in the core.
 */
final class ModulesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class, function (): ModuleRegistry {
            $paths = config('modules.paths', []);

            return new ModuleRegistry(is_array($paths) ? array_values(array_filter($paths, is_string(...))) : []);
        });

        $this->app->scoped(Features::class);

        foreach ($this->app->make(ModuleRegistry::class)->all() as $module) {
            if ($module->provider !== null) {
                $this->app->register($module->provider);
            }
        }
    }
}
