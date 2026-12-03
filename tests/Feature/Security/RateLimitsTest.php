<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Access\DefaultRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Each limited action has its own count. Ordinary use of other pages must never use up the
 * allowance of a small limit (for example the 20 logo uploads a minute).
 */
final class RateLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_other_pages_do_not_use_up_a_small_limit(): void
    {
        $school = $this->makeSchool();
        $owner = $this->withRole($school, DefaultRoles::OWNER);
        $this->actingAs($owner)->fromApp();

        // 30 calls to another limited page (the username check allows 60 a minute).
        for ($i = 0; $i < 30; $i++) {
            $this->getJson('/api/v1/usernames/check?username=amina.k')->assertOk();
        }

        // The logo upload (20 a minute) is still open: it answers about the file, not "too many tries".
        $this->postJson('/api/v1/school/logo', [])->assertUnprocessable();
    }

    public function test_a_small_limit_still_stops_too_many_of_the_same(): void
    {
        $school = $this->makeSchool();
        $owner = $this->withRole($school, DefaultRoles::OWNER);
        $this->actingAs($owner)->fromApp();

        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/v1/school/logo', [])->assertUnprocessable();
        }

        $this->postJson('/api/v1/school/logo', [])->assertTooManyRequests();
    }
}
