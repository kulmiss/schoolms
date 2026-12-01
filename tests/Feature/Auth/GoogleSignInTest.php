<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Factory as Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as GoogleUser;
use Mockery;
use Tests\TestCase;

final class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => 'test-id', 'services.google.client_secret' => 'test-secret']);
    }

    private function googleReturns(string $id, string $email, bool $verified): void
    {
        $google = (new GoogleUser)->setRaw(['email_verified' => $verified])->map(['id' => $id, 'email' => $email, 'name' => 'G']);
        $provider = Mockery::mock(GoogleProvider::class);
        $provider->shouldReceive('user')->andReturn($google);
        $factory = Mockery::mock(Socialite::class);
        $factory->shouldReceive('driver')->with('google')->andReturn($provider);
        $this->app->instance(Socialite::class, $factory);
    }

    public function test_an_existing_account_with_the_same_verified_email_is_linked(): void
    {
        $user = User::factory()->create(['email' => 'teacher@example.com']);
        $this->googleReturns('g-123', 'Teacher@Example.com', true);

        $this->get('/auth/google/callback')->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
        $this->assertSame('g-123', $user->fresh()?->google_id);
    }

    public function test_a_linked_account_signs_in_by_google_id(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com', 'google_id' => 'g-555']);
        $this->googleReturns('g-555', 'new@example.com', true);

        $this->get('/auth/google/callback')->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_unverified_google_emails_are_refused(): void
    {
        User::factory()->create(['email' => 'teacher@example.com']);
        $this->googleReturns('g-1', 'teacher@example.com', false);

        $this->get('/auth/google/callback')->assertRedirect('/login?error=google_unverified');
        $this->assertGuest();
    }

    public function test_google_never_creates_accounts(): void
    {
        $this->googleReturns('g-1', 'stranger@example.com', true);

        $this->get('/auth/google/callback')->assertRedirect('/login?error=no_account');
        $this->assertSame(0, User::query()->count());
    }

    public function test_two_step_still_applies(): void
    {
        User::factory()->create(['email' => 'o@example.com', 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
        $this->googleReturns('g-9', 'o@example.com', true);

        $this->get('/auth/google/callback')->assertRedirect('/login/two-factor');
        $this->assertGuest();
    }

    public function test_when_google_is_not_set_up_the_buttons_go_back(): void
    {
        config(['services.google.client_id' => null]);

        $this->get('/auth/google/redirect')->assertRedirect('/login?error=google_off');
    }
}
