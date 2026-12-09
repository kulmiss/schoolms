<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\LoginEvent;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PasswordLoginTest extends TestCase
{
    use RefreshDatabase;

    private function person(): User
    {
        return User::factory()->create([
            'email' => 'amina@example.com',
            'phone' => '+254700111222',
            'username' => 'amina01',
            'password' => 'secret-pass',
        ]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function logins(): iterable
    {
        yield 'email' => ['amina@example.com'];
        yield 'email any case' => ['AMINA@Example.com'];
        yield 'phone' => ['+254 700 111 222'];
        yield 'username' => ['amina01'];
        yield 'username any case' => [' Amina01 '];
    }

    #[DataProvider('logins')]
    public function test_one_box_accepts_email_phone_or_username(string $login): void
    {
        $user = $this->person();

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => $login, 'password' => 'secret-pass'])
            ->assertOk()
            ->assertJsonPath('two_factor', false)
            ->assertJsonPath('user.id', $user->ulid);

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()?->last_login_at);
        $this->assertSame(1, LoginEvent::query()->where(['user_id' => $user->id, 'result' => 'success'])->count());
    }

    public function test_wrong_password_and_unknown_user_get_the_same_answer(): void
    {
        $this->person();

        $wrong = $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'amina01', 'password' => 'nope-nope'])
            ->assertStatus(422)->json('errors.login.0');
        $unknown = $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'nobody99', 'password' => 'nope-nope'])
            ->assertStatus(422)->json('errors.login.0');

        $this->assertSame($wrong, $unknown);
        $this->assertGuest();
        $this->assertSame(2, LoginEvent::query()->where('result', 'failed')->count());
    }

    public function test_a_user_without_a_password_cannot_sign_in_with_one(): void
    {
        User::factory()->create(['username' => 'pinonly', 'password' => null]);

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'pinonly', 'password' => ''])->assertStatus(422);
        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'pinonly', 'password' => 'anything'])->assertStatus(422);
        $this->assertGuest();
    }

    public function test_too_many_wrong_passwords_are_slowed_down(): void
    {
        $this->person();

        for ($i = 0; $i < 5; $i++) {
            $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'amina01', 'password' => 'wrong'])->assertStatus(422);
        }

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'amina01', 'password' => 'secret-pass'])->assertStatus(429);
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'amina01', 'password' => 'secret-pass'])->assertOk();
    }

    public function test_one_school_is_selected_automatically_after_sign_in(): void
    {
        $school = $this->makeSchool();
        $user = $this->memberOf($school, $this->person());

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'amina01', 'password' => 'secret-pass'])
            ->assertJsonPath('current_school', $school->ulid)
            ->assertJsonCount(1, 'schools');

        $this->fromApp()->getJson('/api/v1/auth/me')->assertJsonPath('current_school', $school->ulid)
            ->assertJsonPath('user.id', $user->ulid)
            ->assertJsonMissingPath('user.password');
    }

    public function test_with_several_schools_the_person_chooses(): void
    {
        [$a, $b, $other] = [$this->makeSchool(), $this->makeSchool(), $this->makeSchool()];
        $user = $this->memberOf($a, $this->person());
        $this->memberOf($b, $user);

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'amina01', 'password' => 'secret-pass'])
            ->assertJsonPath('current_school', null)
            ->assertJsonCount(2, 'schools');

        $this->fromApp()->postJson('/api/v1/auth/school', ['school' => $other->ulid])->assertForbidden();
        $this->fromApp()->postJson('/api/v1/auth/school', ['school' => $b->ulid])->assertJsonPath('current_school', $b->ulid);
        $this->fromApp()->getJson('/api/v1/auth/me')->assertJsonPath('current_school', $b->ulid);
    }

    public function test_me_needs_sign_in(): void
    {
        $this->fromApp()->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_logout(): void
    {
        $this->person();
        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'amina01', 'password' => 'secret-pass'])->assertOk();

        $this->fromApp()->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertGuest('web');
    }

    public function test_sign_out_all_devices_removes_other_sessions_and_tokens(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->person();
        $user->createToken('phone');
        $this->app['db']->table('sessions')->insert([
            ['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 'someone-else', 'user_id' => User::factory()->create()->id, 'payload' => '', 'last_activity' => time()],
        ]);
        $rememberBefore = $user->getRememberToken();

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'amina01', 'password' => 'secret-pass'])->assertOk();
        $this->fromApp()->postJson('/api/v1/auth/logout-everywhere')->assertOk();

        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
        $this->assertDatabaseHas('sessions', ['id' => 'someone-else']);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotSame($rememberBefore, $user->fresh()?->getRememberToken());
        $this->fromApp()->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_login_history_shows_only_my_events(): void
    {
        $this->person();
        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'amina01', 'password' => 'wrong'])->assertStatus(422);
        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'amina01', 'password' => 'secret-pass'])->assertOk();
        LoginEvent::query()->create(['user_id' => User::factory()->create()->id, 'method' => 'password', 'result' => 'success']);

        $this->fromApp()->getJson('/api/v1/auth/login-history')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.result', 'success')
            ->assertJsonPath('data.1.result', 'failed');
    }

    public function test_sign_in_from_another_address_is_refused_before_anything_happens(): void
    {
        $this->person();

        // No Origin/Referer of the app: Sanctum gives no session.
        $this->postJson('/api/v1/auth/login', ['login' => 'amina01', 'password' => 'secret-pass'])
            ->assertStatus(400)
            ->assertJsonPath('code', 'session_unavailable');

        $this->postJson('/api/v1/signup', ['school_name' => 'X'])->assertStatus(400);
        $this->assertSame(0, School::query()->count());
    }
}
