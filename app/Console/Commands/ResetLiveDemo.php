<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Demo\LiveDemo;
use App\Support\DatabaseDump;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Nightly on the live demo (D5, D174): build a fresh demo in a second database, save it as the
 * "ready copy", then load it into the demo database in one go (the demo shows a short
 * maintenance page meanwhile). If building fails, the last good ready copy is loaded instead,
 * so the demo is never left broken. Refuses to run anywhere but the live demo.
 */
#[Signature('demo:reset {--ready-copy : Only load the last ready copy (no new build)}')]
#[Description('Live demo only: rebuild the demo data and load it.')]
final class ResetLiveDemo extends Command
{
    public const BUILD_CONNECTION = 'demo_build';

    public function handle(DatabaseDump $dump): int
    {
        if (! LiveDemo::on()) {
            $this->error('This runs only on the live demo (SCHOOLMS_DEMO_DATABASE=true). Nothing was changed.');

            return self::FAILURE;
        }

        $live = (string) config('database.default');
        $build = $this->buildConfig($live);

        if ($build === null) {
            $this->error('The build database must be a different database from the demo database. Nothing was changed.');

            return self::FAILURE;
        }

        config(['database.connections.'.self::BUILD_CONNECTION => $build]);
        $ready = self::readyCopy();
        $built = false;

        if (! $this->option('ready-copy')) {
            try {
                $this->build($dump, $ready);
                $built = true;
            } catch (Throwable $e) {
                report($e);
                $this->warn('Building a fresh demo failed: '.$e->getMessage());
            } finally {
                DB::purge(self::BUILD_CONNECTION);
            }
        }

        if (! is_file($ready)) {
            $this->error('There is no ready copy to load. The demo was not changed.');

            return self::FAILURE;
        }

        Artisan::call('down', ['--retry' => 60, '--refresh' => 30]);

        try {
            $dump->load($live, $ready);
        } finally {
            Artisan::call('up');
        }

        // Sessions, cache and queue live in the database and were replaced too; a file cache is cleared here.
        if (in_array(config('cache.stores.'.config('cache.default').'.driver'), ['file', 'array'], true)) {
            Cache::flush();
        }

        $this->info($built ? 'The live demo was rebuilt and loaded.' : 'The last ready copy was loaded (no fresh build).');

        return $built || $this->option('ready-copy') ? self::SUCCESS : self::FAILURE;
    }

    public static function readyCopy(): string
    {
        return storage_path('app/demo/ready-copy.'.(config('database.connections.'.config('database.default').'.driver') === 'sqlite' ? 'sqlite' : 'sql'));
    }

    private function build(DatabaseDump $dump, string $ready): void
    {
        $this->line('Building a fresh demo…');

        if (config('database.connections.'.self::BUILD_CONNECTION.'.driver') === 'sqlite') {
            $file = (string) config('database.connections.'.self::BUILD_CONNECTION.'.database');
            @unlink($file);
            touch($file);
        }

        $this->artisan('migrate:fresh', ['--database' => self::BUILD_CONNECTION, '--force' => true]);
        $this->artisan('db:seed', ['--database' => self::BUILD_CONNECTION, '--class' => (string) config('schoolms.demo.seeder'), '--force' => true]);

        // Save under a new name first: a half-written copy never replaces the last good one.
        $next = $ready.'.new';
        $dump->dump(self::BUILD_CONNECTION, $next);

        if (! rename($next, $ready)) {
            throw new \RuntimeException('Could not save the ready copy.');
        }
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function artisan(string $command, array $options): void
    {
        if (Artisan::call($command, $options) !== self::SUCCESS) {
            throw new \RuntimeException("[$command] failed: ".trim(Artisan::output()));
        }
    }

    /**
     * The live connection's settings with the build database, or null when they would be the same database.
     *
     * @return array<string, mixed>|null
     */
    private function buildConfig(string $live): ?array
    {
        $config = (array) config("database.connections.$live");
        $database = (string) ($config['database'] ?? '');
        $name = (string) config('schoolms.demo.build_database');

        if ($name === '') {
            $name = ($config['driver'] ?? null) === 'sqlite'
                ? (preg_replace('/(\.sqlite)?$/', '-build.sqlite', $database, 1) ?? '')
                : $database.'_build';
        }

        if ($database === '' || $database === ':memory:' || $name === '' || $name === $database || realpath($name) === realpath($database) && is_file($name)) {
            return null;
        }

        return ['database' => $name] + $config;
    }
}
