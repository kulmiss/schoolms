<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\ModuleDefinition;
use App\Modules\ModuleRegistry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Writes a working starter module (server, screen, texts and tests) from stubs/module.
 * The new module plugs in without changing any core file (see docs/modules.md).
 */
final class MakeModule extends Command
{
    protected $signature = 'module:make
        {name : Name in StudlyCase, for example Library or LessonPlans}
        {--modules-path= : Where modules live (default: the first folder in config/modules.php)}
        {--js-path= : Where the screen code lives (default: resources/js)}';

    protected $description = 'Make a new module with a starter page, API, table, texts and tests';

    public function handle(ModuleRegistry $registry): int
    {
        $name = (string) $this->argument('name');

        if (preg_match('/^[A-Z][A-Za-z0-9]{1,38}$/', $name) !== 1) {
            $this->error('Use a name in StudlyCase, for example Library or LessonPlans.');

            return self::FAILURE;
        }

        $key = Str::snake($name);
        $title = Str::ucfirst(Str::lower(Str::headline($name)));
        $values = [
            '{{Name}}' => $name,
            '{{key}}' => $key,
            '{{path}}' => Str::kebab($name),
            '{{table}}' => $key.'_items',
            '{{title}}' => $title,
            '{{lower}}' => Str::lower($title),
        ];

        $modules = rtrim((string) ($this->option('modules-path') ?: config('modules.paths.0')), '/');
        $js = rtrim((string) ($this->option('js-path') ?: resource_path('js')), '/');
        $folder = "$modules/$name";

        if (preg_match(ModuleDefinition::KEY_PATTERN, $key) !== 1 || $registry->has($key) || File::exists($folder)
            || File::exists("$js/modules/$key") || File::exists("$js/routes/_authenticated/{$values['{{path}}']}")) {
            $this->error("A module called [$name] (key \"$key\") exists already, or the key is not allowed.");

            return self::FAILURE;
        }

        $files = [
            'module.json.stub' => "$folder/module.json",
            'Provider.php.stub' => "$folder/Providers/{$name}ServiceProvider.php",
            'routes.php.stub' => "$folder/Routes/api.php",
            'Controller.php.stub' => "$folder/Http/Controllers/{$name}Controller.php",
            'Model.php.stub' => "$folder/Models/{$name}Item.php",
            'Factory.php.stub' => "$folder/Database/Factories/{$name}ItemFactory.php",
            'migration.php.stub' => "$folder/Database/Migrations/".now()->format('Y_m_d_His')."_create_{$key}_items_table.php",
            'lang.json.stub' => "$folder/Lang/en.json",
            'Test.php.stub' => "$folder/Tests/{$name}Test.php",
            'page.tsx.stub' => "$js/modules/$key/index.tsx",
            'page.test.tsx.stub' => "$js/modules/$key/$key.test.tsx",
            'locales.json.stub' => "$js/modules/$key/locales/en.json",
            'route.tsx.stub' => "$js/routes/_authenticated/{$values['{{path}}']}/index.tsx",
        ];

        foreach ($files as $stub => $target) {
            File::ensureDirectoryExists(dirname($target));
            File::put($target, strtr(File::get(base_path("stubs/module/$stub")), $values));
            $this->line('  made '.Str::after($target, base_path().'/'));
        }

        // Screen code in the project's style (line breaks depend on the name's length).
        $prettier = base_path('node_modules/.bin/prettier');
        $screen = array_values(array_filter($files, fn (string $file): bool => str_starts_with($file, "$js/")));

        if (is_file($prettier) && Process::path(base_path())->run([$prettier, '--write', ...$screen])->failed()) {
            $this->warn('Prettier could not format the screen files: run "npm run format".');
        }

        $this->info("Module [$name] is ready.");
        $this->line('Next: php artisan migrate && php artisan modules:install, then npm run build (adds the page route).');
        $this->line('Read docs/modules.md before you change it.');

        return self::SUCCESS;
    }
}
