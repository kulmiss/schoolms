<?php

declare(strict_types=1);

namespace App\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base for a module's service provider. Loads the module's migrations, its texts (Lang/*.json) and its school
 * API routes (Routes/api.php) behind the same security as core school routes:
 * signed in, school chosen, school active, staff security, and the module's ON/OFF switch;
 * and its Super Admin routes (Routes/platform.php), if it has any.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    /** The module key from module.json. */
    abstract protected function moduleKey(): string;

    public function boot(): void
    {
        $module = $this->app->make(ModuleRegistry::class)->get($this->moduleKey());

        $this->loadMigrationsFrom($module->path.'/Database/Migrations');

        // Server texts of the module (permission names, messages): Lang/en.json and other languages.
        if (is_dir($module->path.'/Lang')) {
            $this->loadJsonTranslationsFrom($module->path.'/Lang');
        }

        $routes = $module->path.'/Routes/api.php';

        if (is_file($routes) && ! $this->app->routesAreCached()) {
            Route::middleware([
                'api',
                'auth:sanctum',
                'school',
                'school.active',
                'staff.security:idle',
                'staff.security:two-factor',
                // Core modules are always on; others answer 404-style "off" when switched off.
                ...($module->core ? [] : ['feature:'.$module->key]),
            ])->prefix('api/v1')->name('api.v1.')->group($routes);
        }

        // Super Admin routes of the module (no school chosen; every route checks its platform ability).
        $platform = $module->path.'/Routes/platform.php';

        if (is_file($platform) && ! $this->app->routesAreCached()) {
            Route::middleware(['api', 'auth:sanctum', 'throttle:120,1'])->prefix('api/v1/platform')->name('api.v1.platform.')->group($platform);
        }
    }
}
