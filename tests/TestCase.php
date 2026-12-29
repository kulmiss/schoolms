<?php

declare(strict_types=1);

namespace Tests;

use App\Access\Access;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\InteractsWithSchools;

abstract class TestCase extends BaseTestCase
{
    use InteractsWithSchools;

    /**
     * SCHOOLMS_TEST_NOW="2027-07-31 23:30" php artisan test — runs every test on another day, to
     * find tests or code that only work on some dates (year end, leap day, a weekend, holidays).
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (($now = getenv('SCHOOLMS_TEST_NOW')) !== false && $now !== '') {
            $this->travelTo(CarbonImmutable::parse($now));
        }
    }

    /**
     * Switch to another signed-in person in the same test (fresh session, fresh guards).
     */
    protected function switchTo(User $user): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        app(Access::class)->flush();

        return $this->actingAs($user);
    }

    /**
     * Calls the API like the React app does (same-site, with a session cookie).
     */
    protected function fromApp(): static
    {
        return $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost/']);
    }
}
