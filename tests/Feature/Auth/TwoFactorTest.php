<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

final class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private Google2FA $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new Google2FA;
    }

    /**
     * @return array{User, list<string>}
     */
    private function userWithTwoFactor(): array
    {
        $user = User::factory()->create(['username' => 'owner1', 'password' => 'secret-pass']);
        $this->actingAs($user);

        $secret = $this->fromApp()->postJson('/api/v1/auth/two-factor')->assertOk()->json('secret');
        $this->assertIsString($secret);
        $codes = $this->fromApp()->postJson('/api/v1/auth/two-factor/confirm', ['code' => $this->engine->getCurrentOtp($secret)])
            ->assertOk()->json('recovery_codes');
        $this->assertCount(8, $codes);

        $this->app['auth']->forgetGuards();

        return [$user->fresh() ?? $user, $codes];
    }

    /**
     * A code from the NEXT 30-second window (the server accepts one window of clock drift).
     * The current window was already used to confirm the setup.
     */
    private function nextCode(User $user): string
    {
        return $this->engine->oathTotp((string) $user->two_factor_secret, $this->engine->getTimestamp() + 1);
    }

    public function test_setup_returns_a_qr_code_and_needs_a_correct_code(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->fromApp()->postJson('/api/v1/auth/two-factor')->assertOk()->assertJsonStructure(['secret', 'qr_svg']);
        $this->fromApp()->postJson('/api/v1/auth/two-factor/confirm', ['code' => '000000'])->assertStatus(422);

        $this->assertFalse($user->fresh()?->hasTwoFactor());
    }

    public function test_sign_in_asks_for_the_code_and_does_not_sign_in_before(): void
    {
        [$user] = $this->userWithTwoFactor();

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'owner1', 'password' => 'secret-pass'])
            ->assertOk()->assertExactJson(['two_factor' => true]);
        $this->fromApp()->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->fromApp()->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->nextCode($user)])
            ->assertOk()->assertJsonPath('user.id', $user->ulid);
        $this->fromApp()->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_a_code_cannot_be_used_twice(): void
    {
        [$user] = $this->userWithTwoFactor();
        $code = $this->nextCode($user);

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'owner1', 'password' => 'secret-pass']);
        $this->fromApp()->postJson('/api/v1/auth/two-factor-challenge', ['code' => $code])->assertOk();
        $this->fromApp()->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'owner1', 'password' => 'secret-pass']);
        $this->fromApp()->postJson('/api/v1/auth/two-factor-challenge', ['code' => $code])->assertStatus(422);
    }

    public function test_a_recovery_code_works_once(): void
    {
        [, $codes] = $this->userWithTwoFactor();

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'owner1', 'password' => 'secret-pass']);
        $this->fromApp()->postJson('/api/v1/auth/two-factor-challenge', ['recovery_code' => strtolower($codes[0])])->assertOk();
        $this->fromApp()->postJson('/api/v1/auth/logout');
        $this->app['auth']->forgetGuards();

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'owner1', 'password' => 'secret-pass']);
        $this->fromApp()->postJson('/api/v1/auth/two-factor-challenge', ['recovery_code' => $codes[0]])->assertStatus(422);
    }

    public function test_the_challenge_expires_after_5_minutes(): void
    {
        [$user] = $this->userWithTwoFactor();

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'owner1', 'password' => 'secret-pass']);
        $this->travel(6)->minutes();

        $this->fromApp()->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->nextCode($user)])->assertStatus(422);
        $this->assertGuest('web');
    }

    public function test_the_challenge_without_a_password_step_fails(): void
    {
        $this->fromApp()->postJson('/api/v1/auth/two-factor-challenge', ['code' => '123456'])->assertStatus(422);
    }

    public function test_turning_it_off_needs_the_password(): void
    {
        [$user] = $this->userWithTwoFactor();
        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'owner1', 'password' => 'secret-pass']);
        $this->fromApp()->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->nextCode($user)])->assertOk();

        $this->fromApp()->deleteJson('/api/v1/auth/two-factor', ['password' => 'wrong'])->assertStatus(422);
        $this->assertTrue($user->fresh()?->hasTwoFactor());

        $this->fromApp()->deleteJson('/api/v1/auth/two-factor', ['password' => 'secret-pass'])->assertOk();
        $this->assertFalse($user->fresh()?->hasTwoFactor());
    }

    public function test_secrets_are_encrypted_in_the_database(): void
    {
        [$user] = $this->userWithTwoFactor();

        $raw = $this->app['db']->table('users')->where('id', $user->id)->value('two_factor_secret');

        $this->assertNotSame($user->two_factor_secret, $raw);
    }
}
