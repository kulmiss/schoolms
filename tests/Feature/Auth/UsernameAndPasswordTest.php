<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Auth\LoginIdentifier;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

final class UsernameAndPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_usernames_are_reported_available(): void
    {
        $this->actingAs(User::factory()->create())->fromApp()
            ->getJson('/api/v1/usernames/check?username=Amina01')
            ->assertExactJson(['valid' => true, 'available' => true, 'suggestions' => []]);
    }

    public function test_taken_usernames_get_free_valid_suggestions(): void
    {
        $school = $this->makeSchool(['code' => 'ABC']);
        $user = $this->memberOf($school);
        User::factory()->create(['username' => 'amina01']);
        User::factory()->create(['username' => 'amina012']);

        $json = $this->actingAs($user)->fromApp()->getJson('/api/v1/usernames/check?username=amina01')
            ->assertOk()->assertJsonPath('available', false)->json();

        $this->assertCount(3, $json['suggestions']);
        $this->assertContains('amina01.abc', $json['suggestions']);
        $this->assertNotContains('amina012', $json['suggestions']);

        foreach ($json['suggestions'] as $suggestion) {
            $this->assertTrue(LoginIdentifier::isValidUsername($suggestion), $suggestion);
            $this->assertFalse(User::query()->where('username', $suggestion)->exists());
        }
    }

    public function test_invalid_usernames_are_flagged(): void
    {
        $this->actingAs(User::factory()->create())->fromApp()
            ->getJson('/api/v1/usernames/check?username=a')
            ->assertJsonPath('valid', false);
    }

    public function test_username_rules(): void
    {
        foreach (['amina01', 'yusuf.k', 'sara_m', 'abc'] as $ok) {
            $this->assertTrue(LoginIdentifier::isValidUsername($ok), $ok);
        }

        foreach (['ab', '1abc', 'a..b', 'abc.', 'Abc', 'ab cd', str_repeat('a', 33), 'a@b'] as $bad) {
            $this->assertFalse(LoginIdentifier::isValidUsername($bad), $bad);
        }
    }

    public function test_phone_numbers_must_be_international(): void
    {
        $this->assertSame('+251911223344', LoginIdentifier::normalizePhone('+251 91 122 3344'));
        $this->assertNull(LoginIdentifier::normalizePhone('0911223344'));
        $this->assertNull(LoginIdentifier::normalizePhone('+12'));
    }

    public function test_forgot_password_gives_the_same_answer_for_unknown_emails(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.com']);

        $known = $this->fromApp()->postJson('/api/v1/auth/forgot-password', ['email' => 'OWNER@example.com'])->assertOk()->json('message');
        $unknown = $this->fromApp()->postJson('/api/v1/auth/forgot-password', ['email' => 'ghost@example.com'])->assertOk()->json('message');

        $this->assertSame($known, $unknown);
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user): bool {
            return str_contains($n->toMail($user)->actionUrl, '/reset-password?token=');
        });
    }

    public function test_reset_password_with_a_valid_token(): void
    {
        $user = User::factory()->create(['email' => 'owner@example.com']);
        $token = Password::createToken($user);

        $this->fromApp()->postJson('/api/v1/auth/reset-password', [
            'token' => 'wrong', 'email' => 'owner@example.com', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass',
        ])->assertStatus(422);

        $this->fromApp()->postJson('/api/v1/auth/reset-password', [
            'token' => $token, 'email' => 'owner@example.com', 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass',
        ])->assertOk();

        $this->assertTrue(Hash::check('brand-new-pass', (string) $user->fresh()?->password));
    }

    public function test_changing_the_password_needs_the_current_one(): void
    {
        $user = User::factory()->create(['password' => 'old-password']);
        $this->actingAs($user);

        $this->fromApp()->postJson('/api/v1/auth/password', [
            'current_password' => 'wrong', 'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertStatus(422);

        $this->fromApp()->postJson('/api/v1/auth/password', [
            'current_password' => 'old-password', 'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertOk();

        $this->assertTrue(Hash::check('new-password', (string) $user->fresh()?->password));
    }
}
