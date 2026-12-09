<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Billing\TellPlatform;
use App\Models\FeedbackReport;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Operations\DailySummary;
use App\Operations\ErrorCounter;
use App\Operations\Watchdog;
use App\Operations\WatchdogCheck;
use App\Operations\WatchdogChecks;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Notifications\Credits;
use RuntimeException;
use Tests\TestCase;

final class WatchdogTest extends TestCase
{
    use RefreshDatabase;

    private string $backups;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->backups = sys_get_temp_dir().'/watchdog-'.uniqid();
        mkdir($this->backups);
        config([
            'schoolms.backups.key' => 'base64:'.base64_encode(random_bytes(32)),
            'schoolms.backups.path' => $this->backups,
            'schoolms.watchdog.disk_free_percent' => 0,
        ]);
        touch($this->backups.'/schoolms-'.now()->utc()->format('Y-m-d').'-013000.tar.gz.enc');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->backups.'/*') ?: []);
        rmdir($this->backups);
        parent::tearDown();
    }

    public function test_all_is_well_by_default(): void
    {
        $this->artisan('watchdog:check')->expectsOutputToContain('All is well.')->assertSuccessful();
        Queue::assertNotPushed(TellPlatform::class);
    }

    public function test_many_errors_are_told_once_then_again_after_some_hours(): void
    {
        config(['schoolms.watchdog.errors' => 3, 'schoolms.watchdog.repeat_hours' => 6]);
        report(new RuntimeException('one'));
        report(new RuntimeException('two'));
        $this->assertSame([], app(Watchdog::class)->run()['problems'], 'Two errors are below the limit.');

        foreach (range(1, 3) as $i) {
            report(new RuntimeException("error $i"));
        }
        $result = app(Watchdog::class)->run();
        $this->assertSame(['3 server errors in the last 15 minutes. See storage/logs/laravel.log.'], $result['told']);
        Queue::assertPushed(TellPlatform::class, fn (TellPlatform $job): bool => $job->ownerOnly
            && $job->subject === 'SchoolMS watchdog: 1 problem' && str_contains($job->text, '3 server errors'));

        foreach (range(1, 3) as $i) {
            report(new RuntimeException("again $i"));
        }
        $this->assertSame([], app(Watchdog::class)->run()['told'], 'Not told again within 6 hours.');

        $this->travel(7)->hours();
        foreach (range(1, 3) as $i) {
            report(new RuntimeException("later $i"));
        }
        $this->assertCount(1, app(Watchdog::class)->run()['told']);
    }

    public function test_errors_are_counted_per_day_for_the_summary(): void
    {
        report(new RuntimeException('x'));
        report(new RuntimeException('y'));

        $this->assertSame(2, ErrorCounter::onDay(now()->utc()->toDateString()));
    }

    public function test_a_stuck_queue_and_failed_jobs_are_told(): void
    {
        config(['queue.default' => 'database', 'schoolms.watchdog.queue_minutes' => 15]);
        app(Watchdog::class)->run();
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(40)->getTimestamp(), 'created_at' => now()->subMinutes(40)->getTimestamp()]);
        $this->travel(1)->seconds();
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()->utc()->toDateTimeString()]);
        $this->travel(1)->seconds();

        $texts = array_column(app(Watchdog::class)->run()['problems'], 'text');

        $this->assertContains('Jobs are waiting for 40 minutes. Is the queue worker running?', $texts);
        $this->assertContains('1 background jobs failed since the last check. See: php artisan queue:failed', $texts);
        $this->assertNotContains('1 background jobs failed since the last check. See: php artisan queue:failed', array_column(app(Watchdog::class)->run()['problems'], 'text'), 'Counted once.');
    }

    public function test_a_long_job_being_run_is_not_a_stuck_queue(): void
    {
        config(['queue.default' => 'database']);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 1, 'reserved_at' => now()->subMinutes(40)->getTimestamp(),
            'available_at' => now()->subMinutes(41)->getTimestamp(), 'created_at' => now()->subMinutes(41)->getTimestamp()]);

        $this->assertSame([], $this->texts());
    }

    public function test_a_job_failing_during_a_check_is_counted_once_by_the_next_check(): void
    {
        app(Watchdog::class)->run();
        // Written with a time just after this check's "now": it belongs to the next check.
        DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()->utc()->addSeconds(5)->toDateTimeString()]);
        $this->travel(1)->seconds();
        $this->assertSame([], $this->texts());

        $this->travel(10)->seconds();
        $this->assertSame(['1 background jobs failed since the last check. See: php artisan queue:failed'], $this->texts());
    }

    public function test_backups_that_are_off_missing_or_old_are_told(): void
    {
        array_map('unlink', glob($this->backups.'/*') ?: []);
        $this->assertContains('There is no backup yet. Run: php artisan backup:run', $this->texts());

        touch($this->backups.'/schoolms-2026-12-01-013000.tar.gz.enc', time() - 30 * 3600);
        $this->assertContains('The newest backup is 30 hours old. Check the scheduler and php artisan backup:run.', $this->texts());

        config(['schoolms.backups.key' => '']);
        $this->assertSame([], $this->texts(), 'Off is fine while developing.');
        $this->app->detectEnvironment(fn (): string => 'production');
        $this->assertSame(['Backups are OFF: set SCHOOLMS_BACKUP_KEY (php artisan backup:key).'], $this->texts());
    }

    public function test_a_full_disk_is_told(): void
    {
        config(['schoolms.watchdog.disk_free_percent' => 101]);

        $this->assertMatchesRegularExpression('/^Only \d+% of the disk is free/', $this->texts()[0] ?? '');
    }

    public function test_schools_low_on_sms_credits_are_told(): void
    {
        config(['schoolms.watchdog.low_sms_credits' => 50]);
        $low = School::factory()->create(['name' => 'Hope Primary']);
        $fine = School::factory()->create(['name' => 'Big School']);
        $demo = School::factory()->create(['name' => 'Demo', 'is_demo' => true]);
        $quiet = School::factory()->create(['name' => 'Quiet School']);
        $credits = app(Credits::class);

        foreach ([[$low, 100, 60], [$fine, 500, 10], [$demo, 100, 90]] as [$school, $added, $used]) {
            $this->inSchool($school, fn () => $credits->add($school, $added, 'test', null));
            DB::table('message_credits')->insert(['school_id' => $school->id, 'kind' => 'used', 'change' => -$used, 'created_at' => now()->subDays(2), 'updated_at' => now()]);
        }
        // Used long ago only: not an active SMS school.
        $this->inSchool($quiet, fn () => $credits->add($quiet, 20, 'test', null));
        DB::table('message_credits')->insert(['school_id' => $quiet->id, 'kind' => 'used', 'change' => -10, 'created_at' => now()->subDays(60), 'updated_at' => now()]);

        $this->assertSame(['Hope Primary has only 40 SMS/WhatsApp credits left.'], $this->texts());
    }

    public function test_a_broken_check_is_itself_a_problem(): void
    {
        app(WatchdogChecks::class)->register('broken', BrokenCheck::class);

        $this->assertContains('The "broken" check itself failed: RuntimeException.', $this->texts());
    }

    public function test_the_daily_summary_tells_yesterday_in_a_few_lines(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 06:50', 'UTC'));
        $pro = Plan::query()->where('key', 'pro')->value('id');
        $old = School::factory()->create(['created_at' => '2026-11-01 10:00:00', 'plan_id' => $pro]);
        $new = School::factory()->create(['created_at' => '2026-12-04 09:00:00']);
        School::factory()->create(['is_demo' => true, 'created_at' => '2026-12-04 09:00:00']);
        School::factory()->create(['status' => School::STATUS_CLOSED, 'created_at' => '2026-10-01 09:00:00']);
        foreach ([$old, $new] as $school) {
            $this->inSchool($school, fn () => Membership::factory()->count(2)->create());
        }
        $this->inSchool($old, function (): void {
            PlatformInvoice::factory()->create(['status' => PlatformInvoice::PAID, 'paid_on' => '2026-12-04', 'total' => 6900]);
            PlatformInvoice::factory()->create(['status' => PlatformInvoice::PAID, 'paid_on' => '2026-12-03', 'total' => 100]);
            PlatformInvoice::factory()->create(['status' => PlatformInvoice::UNPAID, 'total' => 24900]);
            FeedbackReport::factory()->create(['created_at' => '2026-12-04 12:00:00']);
            FeedbackReport::factory()->create(['created_at' => '2026-12-03 12:00:00']);
        });
        report(new RuntimeException('yesterday?'));

        $summary = app(DailySummary::class)->for(CarbonImmutable::parse('2026-12-04', 'UTC'));

        $this->assertSame('SchoolMS daily summary — 2026-12-04', $summary['subject']);
        $lines = explode("\n", $summary['text']);
        $this->assertSame('Schools: 2 open (+1 new), 1 on a paid plan', $lines[0]);
        $this->assertSame('People: 4 active', $lines[1]);
        $this->assertSame('Money: 1 invoice paid ($69.00), 1 unpaid ($249.00)', $lines[2]);
        $this->assertSame('Waiting for you: 0 upgrade requests, 1 new feedback, 0 closing requests', $lines[3]);
        $this->assertStringStartsWith('Health: 0 errors, 0 failed jobs, last backup ', $lines[4]);

        $this->artisan('summary:daily', ['--day' => '2026-12-04'])->expectsOutputToContain('Schools: 2 open')->assertSuccessful();
        Queue::assertPushed(TellPlatform::class, fn (TellPlatform $job): bool => $job->ownerOnly && $job->subject === 'SchoolMS daily summary — 2026-12-04');
        $this->artisan('summary:daily', ['--day' => '2026-13-40'])->expectsOutputToContain('Use a day like')->assertFailed();
    }

    public function test_operations_are_scheduled_but_not_on_the_live_demo(): void
    {
        $events = collect(app(Schedule::class)->events());
        $expected = ['backup:run' => '30 1 * * *', 'backup:telegram' => '40 2 * * 0', 'backup:check' => '10 4 * * 0', 'watchdog:check' => '*/15 * * * *', 'summary:daily' => '50 6 * * *'];

        foreach ($expected as $command => $cron) {
            $event = $events->first(fn ($e): bool => str_contains((string) $e->command, $command));
            $this->assertNotNull($event, $command);
            $this->assertSame($cron, $event->expression, $command);
            config(['schoolms.demo_database' => true]);
            $this->assertFalse($event->filtersPass($this->app), "$command must not run on the demo");
            config(['schoolms.demo_database' => false]);
            $this->assertTrue($event->filtersPass($this->app));
        }
    }

    /** @return list<string> */
    private function texts(): array
    {
        return array_column(app(Watchdog::class)->run()['problems'], 'text');
    }
}

final class BrokenCheck implements WatchdogCheck
{
    public function problems(): array
    {
        throw new RuntimeException('broken');
    }
}
