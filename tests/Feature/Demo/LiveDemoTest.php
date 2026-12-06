<?php

declare(strict_types=1);

namespace Tests\Feature\Demo;

use App\Access\DefaultRoles;
use App\Console\Commands\ResetLiveDemo;
use App\Demo\LiveDemo;
use App\Http\Middleware\LiveDemoGuard;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class LiveDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_never_sends_real_messages(): void
    {
        config(['schoolms.demo_database' => false, 'mail.default' => 'smtp', 'schoolms.notifications.fake' => false]);
        LiveDemo::silence();
        $this->assertSame('smtp', config('mail.default'));
        $this->assertFalse(config('schoolms.notifications.fake'));

        config(['schoolms.demo_database' => true]);
        LiveDemo::silence();
        $this->assertSame('log', config('mail.default'));
        $this->assertTrue(config('schoolms.notifications.fake'));
    }

    public function test_the_app_knows_it_is_the_live_demo(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/v1/auth/session')->assertOk()->assertJsonPath('me.live_demo', null);

        config(['schoolms.demo_database' => true, 'schoolms.landing.main_url' => '']);
        $this->actingAs($user)->getJson('/api/v1/auth/session')->assertOk()->assertJsonPath('me.live_demo', ['signup_url' => null]);

        config(['schoolms.landing.main_url' => 'https://schoolms.example/']);
        $this->actingAs($user)->getJson('/api/v1/auth/session')->assertJsonPath('me.live_demo.signup_url', 'https://schoolms.example/sign-up');
    }

    public function test_changes_that_lock_others_out_are_refused_on_the_demo_only(): void
    {
        $user = User::factory()->create(['password' => 'demo-password']);
        $change = ['current_password' => 'demo-password', 'password' => 'a-new-password-1', 'password_confirmation' => 'a-new-password-1'];

        config(['schoolms.demo_database' => true]);
        $this->actingAs($user)->postJson('/api/v1/auth/password', $change)->assertForbidden()->assertJsonPath('code', 'demo_blocked');
        $this->actingAs($user)->postJson('/api/v1/auth/two-factor')->assertForbidden()->assertJsonPath('code', 'demo_blocked');
        $this->postJson('/api/v1/signup', [])->assertForbidden()->assertJsonPath('code', 'demo_blocked');
        $this->assertTrue(password_verify('demo-password', (string) $user->fresh()?->password));

        config(['schoolms.demo_database' => false]);
        $this->actingAs($user)->postJson('/api/v1/auth/password', $change)->assertJsonMissingPath('code');
        $this->postJson('/api/v1/signup', [])->assertJsonMissing(['code' => 'demo_blocked']);
    }

    public function test_the_guard_blocks_the_staff_two_step_setting_but_not_other_settings(): void
    {
        config(['schoolms.demo_database' => true]);
        $guard = new LiveDemoGuard;
        $route = Route::getRoutes()->getByName('api.v1.school.settings');
        $this->assertNotNull($route);

        $send = function (array $settings) use ($guard, $route): int {
            $request = Request::create('/api/v1/school/settings', 'PATCH', ['settings' => $settings]);
            $request->setRouteResolver(fn () => $route->bind($request));

            return $guard->handle($request, fn () => response('passed'))->getStatusCode();
        };

        $this->assertSame(403, $send(['security.require_two_factor_staff' => true]));
        $this->assertSame(403, $send(['security.require_two_factor_staff' => '1']));
        $this->assertSame(200, $send(['security.require_two_factor_staff' => false]));
        $this->assertSame(200, $send(['general.motto' => 'Learn and grow']));

        $read = Request::create('/api/v1/school/settings', 'GET');
        $this->assertSame(200, $guard->handle($read, fn () => response('passed'))->getStatusCode());
    }

    public function test_the_demo_address_opens_the_app_and_is_never_indexed(): void
    {
        $this->withoutVite();
        config(['schoolms.demo_database' => true]);

        $this->get('/')->assertOk()->assertSee('<div id="app"></div>', false)->assertDontSee('Run your school');
        $this->assertSame("User-agent: *\nDisallow: /\n", $this->get('/robots.txt')->getContent());
    }

    public function test_the_nightly_reset_is_scheduled_only_on_the_demo(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($e): bool => str_contains((string) $e->command, 'demo:reset'));
        $this->assertNotNull($event);
        $this->assertSame('40 3 * * *', $event->expression);

        config(['schoolms.demo_database' => false]);
        $this->assertFalse($event->filtersPass($this->app));
        config(['schoolms.demo_database' => true]);
        $this->assertTrue($event->filtersPass($this->app));
    }

    public function test_reset_refuses_to_run_outside_the_live_demo(): void
    {
        config(['schoolms.demo_database' => false]);
        $storage = sys_get_temp_dir().'/demo-refuse-'.uniqid();
        mkdir($storage);
        $this->app->useStoragePath($storage);

        $this->artisan('demo:reset')->expectsOutputToContain('only on the live demo')->assertFailed();
        $this->assertFileDoesNotExist(ResetLiveDemo::readyCopy());
        $this->assertSame([], array_values(array_diff(scandir($storage) ?: [], ['.', '..'])), 'Nothing was written.');
        rmdir($storage);
    }

    public function test_people_cannot_be_suspended_on_the_demo(): void
    {
        // So the logins on the landing page keep working for every visitor.
        $school = $this->makeSchool();
        $owner = $this->withRole($school, DefaultRoles::OWNER);
        $teacher = $this->withRole($school, DefaultRoles::TEACHER);
        $membership = $this->inSchool($school, fn () => Membership::query()->where('user_id', $teacher->id)->value('ulid'));

        config(['schoolms.demo_database' => true]);
        $this->actingAs($owner)->fromApp()
            ->patchJson("/api/v1/members/$membership/status", ['status' => 'suspended'])
            ->assertForbidden()->assertJsonPath('code', 'demo_blocked');
        $this->assertSame(Membership::STATUS_ACTIVE, $this->inSchool($school, fn () => Membership::query()->where('user_id', $teacher->id)->value('status')));

        config(['schoolms.demo_database' => false]);
        $this->actingAs($owner)->fromApp()
            ->patchJson("/api/v1/members/$membership/status", ['status' => 'suspended'])
            ->assertOk();
    }
}
