<?php

declare(strict_types=1);

namespace Tests\Feature\Demo;

use App\Console\Commands\ResetLiveDemo;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\Support\TinyDemoSeeder;
use Tests\TestCase;

/** The nightly live demo reset, on SQLite files (the real thing uses MySQL/MariaDB dumps). */
final class ResetLiveDemoTest extends TestCase
{
    private string $dir;

    private string $live;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/demo-reset-'.uniqid();
        mkdir($this->dir.'/storage/framework/cache', 0777, true);
        // The ready copy is written under storage/: never touch the real one.
        $this->app->useStoragePath($this->dir.'/storage');
        $this->live = $this->dir.'/demo.sqlite';
        touch($this->live);

        config([
            'database.connections.demo_live' => ['driver' => 'sqlite', 'database' => $this->live, 'prefix' => '', 'foreign_key_constraints' => true],
            'database.default' => 'demo_live',
            'schoolms.demo_database' => true,
            'schoolms.demo.build_database' => '',
            'schoolms.demo.seeder' => TinyDemoSeeder::class,
        ]);
        Artisan::call('migrate', ['--force' => true]);
        TinyDemoSeeder::$fail = false;
    }

    protected function tearDown(): void
    {
        DB::disconnect('demo_live');
        DB::disconnect(ResetLiveDemo::BUILD_CONNECTION);
        Process::run(['rm', '-rf', $this->dir]);
        TinyDemoSeeder::$fail = false;
        parent::tearDown();
    }

    public function test_the_build_database_is_never_the_demo_database(): void
    {
        // Checked before anything connects: a MySQL demo named "schoolms_demo" and the same build name.
        config([
            'database.connections.demo_mysql' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'database' => 'schoolms_demo', 'username' => 'x', 'password' => 'x'],
            'database.default' => 'demo_mysql',
            'schoolms.demo_database' => true,
            'schoolms.demo.build_database' => 'schoolms_demo',
        ]);

        $this->artisan('demo:reset')->expectsOutputToContain('must be a different database')->assertFailed();
    }

    public function test_a_fresh_demo_replaces_what_visitors_changed(): void
    {
        DB::table('sessions')->insert(['id' => 'visitor', 'payload' => 'x', 'last_activity' => time()]);
        $this->assertSame(0, DB::table('schools')->count());

        $this->artisan('demo:reset')->expectsOutputToContain('rebuilt and loaded')->assertSuccessful();

        $this->assertSame(['Sunrise Demo School'], DB::table('schools')->pluck('name')->all());
        $this->assertSame(0, DB::table('sessions')->count());
        $this->assertFileExists(ResetLiveDemo::readyCopy());
        $this->assertFileDoesNotExist(ResetLiveDemo::readyCopy().'.new');
        $this->assertFileExists($this->dir.'/demo-build.sqlite');
        $this->assertFalse(app()->isDownForMaintenance());

        // A visitor renames the school; the next night it is back.
        DB::table('schools')->update(['name' => 'Renamed by a visitor']);
        $this->artisan('demo:reset')->assertSuccessful();
        $this->assertSame(['Sunrise Demo School'], DB::table('schools')->pluck('name')->all());
    }

    public function test_a_failed_build_loads_the_last_ready_copy(): void
    {
        $this->artisan('demo:reset')->assertSuccessful();
        DB::table('schools')->update(['name' => 'Renamed by a visitor']);
        TinyDemoSeeder::$fail = true;

        $this->artisan('demo:reset')
            ->expectsOutputToContain('Building a fresh demo failed')
            ->expectsOutputToContain('last ready copy was loaded')
            ->assertFailed();

        $this->assertSame(['Sunrise Demo School'], DB::table('schools')->pluck('name')->all());
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_with_no_ready_copy_a_failed_build_changes_nothing(): void
    {
        DB::table('sessions')->insert(['id' => 'visitor', 'payload' => 'x', 'last_activity' => time()]);
        TinyDemoSeeder::$fail = true;

        $this->artisan('demo:reset')->expectsOutputToContain('no ready copy')->assertFailed();

        $this->assertSame(1, DB::table('sessions')->count());
        $this->assertFalse(app()->isDownForMaintenance());
    }

    public function test_the_ready_copy_alone_can_be_loaded(): void
    {
        $this->artisan('demo:reset')->assertSuccessful();
        DB::table('schools')->update(['name' => 'Renamed by a visitor']);
        TinyDemoSeeder::$fail = true;

        $this->artisan('demo:reset', ['--ready-copy' => true])->expectsOutputToContain('last ready copy was loaded')->assertSuccessful();
        $this->assertSame(['Sunrise Demo School'], DB::table('schools')->pluck('name')->all());
    }
}
