<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Models\Branch;
use App\Tenancy\CurrentSchool;
use App\Tenancy\MissingSchoolContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class QueueSchoolContextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database', 'cache.default' => 'array']);
    }

    public function test_a_queued_job_runs_in_the_school_it_was_dispatched_from(): void
    {
        [$a, $b] = [$this->makeSchool(), $this->makeSchool()];
        $this->inSchool($a, fn () => Branch::factory()->count(2)->create());
        $this->inSchool($b, fn () => Branch::factory()->count(5)->create());

        // A block closure (not fn) so the job is sent while school A is still selected.
        $this->inSchool($a, function (): void {
            CountBranchesJob::dispatch();
        });
        $this->assertFalse($this->context()->has());

        $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true])->assertExitCode(0);

        $this->assertSame(['school' => $a->id, 'branches' => 2], Cache::get('job-result'));
    }

    public function test_a_job_dispatched_without_a_school_has_no_school(): void
    {
        $school = $this->makeSchool();
        $this->context()->set($school);
        $this->context()->forget();

        CountBranchesJob::dispatch();
        $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true])->assertExitCode(0);

        $this->assertSame(['school' => null, 'branches' => 'blocked'], Cache::get('job-result'));
    }
}

final class CountBranchesJob implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function handle(CurrentSchool $context): void
    {
        try {
            $branches = Branch::query()->count();
        } catch (MissingSchoolContext) {
            $branches = 'blocked';
        }

        Cache::put('job-result', ['school' => $context->id(), 'branches' => $branches]);
    }
}
