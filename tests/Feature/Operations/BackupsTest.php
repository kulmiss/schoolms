<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Backups\Backups;
use App\Billing\TellPlatform;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Daily backups, the weekly Telegram copy and restores, on SQLite files in a temporary folder. */
final class BackupsTest extends TestCase
{
    private string $dir;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/backups-test-'.uniqid();
        mkdir($this->dir.'/storage/app/private/schools/1', 0777, true);
        mkdir($this->dir.'/storage/framework/cache', 0777, true);
        $this->app->useStoragePath($this->dir.'/storage');
        touch($this->dir.'/live.sqlite');
        touch($this->dir.'/check.sqlite');
        $this->key = base64_encode(random_bytes(32));

        config([
            'database.connections.live' => ['driver' => 'sqlite', 'database' => $this->dir.'/live.sqlite', 'prefix' => '', 'foreign_key_constraints' => true],
            'database.default' => 'live',
            'schoolms.backups.key' => 'base64:'.$this->key,
            'schoolms.backups.path' => $this->dir.'/backups',
            'schoolms.backups.check_database' => $this->dir.'/check.sqlite',
            'schoolms.platform_alerts.telegram_bot_token' => 'test-bot-token',
            'schoolms.platform_alerts.telegram_chat_id' => '123',
        ]);
        Artisan::call('migrate', ['--force' => true]);
        DB::table('schools')->insert(['name' => 'Hillside School', 'code' => 'HS', 'ulid' => strtolower((string) Str::ulid()), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        file_put_contents($this->dir.'/storage/app/private/schools/1/medical-note.txt', 'Allergic to peanuts');
        Queue::fake();
    }

    protected function tearDown(): void
    {
        DB::disconnect('live');
        DB::disconnect('backup_check');
        Process::run(['rm', '-rf', $this->dir]);
        parent::tearDown();
    }

    public function test_a_backup_holds_the_database_and_the_private_files_and_restores(): void
    {
        $this->artisan('backup:run')->expectsOutputToContain('Backup made')->assertSuccessful();
        $file = app(Backups::class)->latest();
        $this->assertNotNull($file);
        $this->assertMatchesRegularExpression('/schoolms-\d{4}-\d{2}-\d{2}-\d{6}\.tar\.gz\.enc$/', $file);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($file)), -4));
        $this->assertStringNotContainsString('Hillside', (string) file_get_contents($file));
        $this->assertSame([], glob($this->dir.'/backups/.work-*') ?: [], 'The work folder is cleaned up.');

        // A change after the backup, then a full live restore puts everything back.
        DB::table('schools')->update(['name' => 'Changed']);
        unlink($this->dir.'/storage/app/private/schools/1/medical-note.txt');

        $this->artisan('backup:restore', ['--force' => true, '--files' => true, '--no-interaction' => true])
            ->expectsOutputToContain('1 schools')->assertSuccessful();

        $this->assertSame('Hillside School', DB::table('schools')->value('name'));
        $this->assertSame('Allergic to peanuts', file_get_contents($this->dir.'/storage/app/private/schools/1/medical-note.txt'));
    }

    public function test_the_live_database_is_never_replaced_by_mistake(): void
    {
        $this->artisan('backup:run')->assertSuccessful();
        DB::table('schools')->update(['name' => 'Kept']);

        $this->artisan('backup:restore')->expectsOutputToContain('LIVE database')->assertFailed();
        $this->artisan('backup:restore', ['--force' => true])
            ->expectsQuestion('Everything in the live database will be replaced by '.basename((string) app(Backups::class)->latest()).'. Type RESTORE to go on', 'no')
            ->assertFailed();
        $this->artisan('backup:restore', ['--database' => $this->dir.'/check.sqlite', '--files' => true])->assertFailed();

        $this->assertSame('Kept', DB::table('schools')->value('name'));
    }

    public function test_a_restore_into_another_database_leaves_the_live_one_alone(): void
    {
        $this->artisan('backup:run')->assertSuccessful();
        DB::table('schools')->update(['name' => 'Live now']);

        $this->artisan('backup:restore', ['--database' => $this->dir.'/check.sqlite'])->expectsOutputToContain('1 schools')->assertSuccessful();

        $this->assertSame('Live now', DB::table('schools')->value('name'));
        $this->assertSame('Hillside School', DB::connection('backup_check')->table('schools')->value('name'));
    }

    public function test_the_weekly_restore_test_passes_and_tells_the_owner_when_it_fails(): void
    {
        $this->artisan('backup:check')->expectsOutputToContain('restore test failed: there is no backup')->assertFailed();
        Queue::assertPushed(TellPlatform::class, fn (TellPlatform $job): bool => $job->subject === 'SchoolMS restore test FAILED' && $job->ownerOnly);

        $this->artisan('backup:run')->assertSuccessful();
        $this->artisan('backup:check')->expectsOutputToContain('Restore test passed')->assertSuccessful();

        config(['schoolms.backups.check_database' => $this->dir.'/live.sqlite']);
        $this->artisan('backup:check')->expectsOutputToContain('must not be the live database')->assertFailed();

        config(['schoolms.backups.check_database' => '']);
        $this->artisan('backup:check')->expectsOutputToContain('restore test is off')->assertSuccessful();
    }

    public function test_the_restore_test_fails_when_the_copy_misses_tables(): void
    {
        $this->artisan('backup:run')->assertSuccessful();
        // A table added after the backup (e.g. a new update): the copy is not complete.
        DB::statement('CREATE TABLE added_later (id integer primary key)');

        $this->artisan('backup:check')->expectsOutputToContain('tables, the live database')->assertFailed();
    }

    public function test_the_newest_backup_is_always_kept_even_when_old(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 03:00', 'UTC'));
        mkdir($this->dir.'/backups');
        touch($this->dir.'/backups/schoolms-2026-11-03-013000.tar.gz.enc');

        $this->assertSame(0, app(Backups::class)->prune());
        $this->assertCount(1, app(Backups::class)->all());
    }

    public function test_without_a_key_the_backup_fails_loudly(): void
    {
        config(['schoolms.backups.key' => '']);

        $this->artisan('backup:run')->expectsOutputToContain('SCHOOLMS_BACKUP_KEY')->assertFailed();
        Queue::assertPushed(TellPlatform::class, fn (TellPlatform $job): bool => $job->subject === 'SchoolMS backup FAILED' && $job->ownerOnly);
        $this->assertNull(app(Backups::class)->latest());
    }

    public function test_old_backups_are_removed_but_weekly_ones_and_the_newest_stay(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 03:00', 'UTC'));
        mkdir($this->dir.'/backups');
        $make = fn (string $day) => touch($this->dir."/backups/schoolms-$day-013000.tar.gz.enc");
        // 2026-11-29, 11-22, 11-15 and 10-11 are Sundays.
        foreach (['2026-12-05', '2026-11-22', '2026-11-21', '2026-11-29', '2026-11-15', '2026-10-11', '2026-10-04'] as $day) {
            $make($day);
        }
        config(['schoolms.backups.keep_days' => 14, 'schoolms.backups.keep_weeks' => 8]);

        $this->assertSame(2, app(Backups::class)->prune());

        $left = array_map(fn (string $f): string => substr(basename($f), 9, 10), app(Backups::class)->all());
        // 11-21 (14 days old, not a Sunday) and 10-04 (Sunday, but 9 weeks old) are gone.
        $this->assertSame(['2026-12-05', '2026-11-29', '2026-11-22', '2026-11-15', '2026-10-11'], $left);
    }

    public function test_the_weekly_copy_goes_to_telegram_in_parts_without_the_key(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        config(['schoolms.backups.telegram_part' => 4096]);
        $this->artisan('backup:run')->assertSuccessful();
        $file = (string) app(Backups::class)->latest();
        $parts = (int) ceil(filesize($file) / 4096);
        $this->assertGreaterThan(1, $parts);

        $this->artisan('backup:telegram')->expectsOutputToContain("in $parts parts")->assertSuccessful();

        $sent = '';
        $recorded = Http::recorded();
        $this->assertCount($parts, $recorded);
        foreach ($recorded as $i => [$request]) {
            /** @var Request $request */
            $this->assertSame('https://api.telegram.org/bottest-bot-token/sendDocument', $request->url());
            $this->assertStringNotContainsString($this->key, $request->body());
            $this->assertStringContainsString('part '.($i + 1)." of $parts", $request->body());
            foreach ($request->data() as $field) {
                if (($field['name'] ?? null) === 'document') {
                    $sent .= $field['contents'];
                }
            }
        }
        $this->assertSame(hash_file('sha256', $file), hash('sha256', $sent), 'The parts join back into the same file.');
    }

    public function test_a_refused_telegram_copy_tells_the_owner(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 413)]);
        $this->artisan('backup:run')->assertSuccessful();

        $this->artisan('backup:telegram')->expectsOutputToContain('HTTP 413')->assertFailed();
        Queue::assertPushed(TellPlatform::class, fn (TellPlatform $job): bool => $job->subject === 'SchoolMS weekly backup copy FAILED');
    }

    public function test_the_key_command_prints_a_working_key(): void
    {
        $this->artisan('backup:key')->expectsOutputToContain('SCHOOLMS_BACKUP_KEY=base64:')->assertSuccessful();
    }
}
