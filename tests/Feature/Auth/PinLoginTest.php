<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Models\LoginEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class PinLoginTest extends TestCase
{
    use RefreshDatabase;

    private function student(): User
    {
        return User::factory()->create(['email' => null, 'username' => 'yusuf.k', 'password' => null, 'pin_hash' => Hash::make('482913')]);
    }

    private function tryPin(string $pin, string $username = 'yusuf.k'): TestResponse
    {
        return $this->fromApp()->postJson('/api/v1/auth/pin-login', ['username' => $username, 'pin' => $pin]);
    }

    public function test_a_young_student_signs_in_with_username_and_pin(): void
    {
        $student = $this->student();

        $this->tryPin('482913', 'Yusuf.K')->assertOk()->assertJsonPath('user.id', $student->ulid);
        $this->assertAuthenticatedAs($student);
    }

    public function test_five_wrong_pins_lock_the_account_for_15_minutes(): void
    {
        $student = $this->student();

        for ($i = 1; $i <= 5; $i++) {
            $this->tryPin('000000')->assertStatus(422);
        }

        // Even the right PIN is refused while locked.
        $this->tryPin('482913')->assertStatus(429)->assertJsonPath('errors.username.0', 'Too many tries. Please wait 15 minutes.');
        $this->assertGuest();
        $this->assertSame(1, LoginEvent::query()->where(['user_id' => $student->id, 'result' => 'locked'])->count());

        $this->travel(14)->minutes();
        $this->tryPin('482913')->assertStatus(429);

        $this->travel(2)->minutes();
        $this->tryPin('482913')->assertOk();
    }

    public function test_the_lock_is_per_username_and_can_be_cleared_by_staff(): void
    {
        $this->student();
        User::factory()->create(['username' => 'sara.m', 'pin_hash' => Hash::make('111222')]);

        for ($i = 0; $i < 5; $i++) {
            $this->tryPin('000000');
        }

        $this->tryPin('111222', 'sara.m')->assertOk();

        RateLimiter::clear(SessionController::pinThrottleKey('YUSUF.K'));
        $this->tryPin('482913')->assertOk();
    }

    public function test_unknown_usernames_get_the_same_answer_and_also_lock(): void
    {
        $this->student();

        $unknown = $this->tryPin('000000', 'ghost.user')->assertStatus(422)->json('errors.username.0');
        $wrong = $this->tryPin('000000')->assertStatus(422)->json('errors.username.0');
        $this->assertSame($unknown, $wrong);

        for ($i = 0; $i < 4; $i++) {
            $this->tryPin('000000', 'ghost.user');
        }
        $this->tryPin('000000', 'ghost.user')->assertStatus(429);
    }

    public function test_a_user_without_a_pin_cannot_use_pin_sign_in(): void
    {
        User::factory()->create(['username' => 'teacher1', 'password' => 'secret-pass', 'pin_hash' => null]);

        $this->tryPin('000000', 'teacher1')->assertStatus(422);
        $this->assertGuest();
    }
}
