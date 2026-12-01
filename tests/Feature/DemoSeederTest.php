<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Activity\ChainVerifier;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

final class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_a_complete_demo_school_once(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $school = School::query()->where('code', DemoSeeder::CODE)->sole();
        $this->assertTrue($school->is_demo);
        $this->assertSame('pro', $school->plan?->key);
        $this->assertNotNull($school->setup_completed_at);

        $this->inSchool($school, function (): void {
            $this->assertSame(7, Membership::query()->count());
            $this->assertSame(2, Branch::query()->count());
            $this->assertTrue(Role::query()->where('name', 'Librarian')->exists());
            $this->assertTrue(Role::query()->onlyTrashed()->where('name', 'Old exam team')->exists());
        });

        $this->assertTrue(app(ChainVerifier::class)->verify($school)->ok());
        // Tests run as "testing", not "local": no Super Admin account is made.
        $this->assertFalse(User::query()->whereNotNull('platform_role')->exists());
    }

    public function test_demo_people_can_sign_in(): void
    {
        $this->seed(DemoSeeder::class);

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'demo.teacher1', 'password' => DemoSeeder::PASSWORD])
            ->assertOk()->assertJsonPath('user.name', 'Halima Noor');
    }

    public function test_it_refuses_to_run_on_a_real_server(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['schoolms.demo_database' => false]);

        $this->expectException(RuntimeException::class);
        // Called directly: "artisan db:seed" in production would stop at its own confirm prompt first.
        $this->app->make(DemoSeeder::class)->setContainer($this->app)->__invoke();
    }

    public function test_the_demo_database_may_have_it(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['schoolms.demo_database' => true]);

        $this->assertTrue(DemoSeeder::allowed());
    }
}
