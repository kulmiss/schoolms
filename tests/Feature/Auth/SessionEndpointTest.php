<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Access\DefaultRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SessionEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_get_200_with_no_person(): void
    {
        $this->fromApp()->getJson('/api/v1/auth/session')->assertOk()->assertExactJson(['me' => null]);
    }

    public function test_signed_in_people_get_their_details(): void
    {
        $school = $this->makeSchool();
        $user = $this->withRole($school, DefaultRoles::TEACHER);

        $this->actingAs($user)->fromApp()->getJson('/api/v1/auth/session')
            ->assertOk()
            ->assertJsonPath('me.user.id', $user->ulid)
            ->assertJsonPath('me.current_school', $school->ulid);
    }

    public function test_the_app_gets_the_school_date_and_money_format(): void
    {
        $school = $this->makeSchool([
            'timezone' => 'Africa/Addis_Ababa', 'calendar' => 'ethiopian', 'date_format' => 'DD.MM.YYYY', 'currency' => 'ETB',
        ]);
        $user = $this->withRole($school, DefaultRoles::TEACHER);

        $this->actingAs($user)->fromApp()->getJson('/api/v1/auth/session')->assertOk()
            ->assertJsonPath('me.school', [
                'timezone' => 'Africa/Addis_Ababa', 'calendar' => 'ethiopian', 'date_format' => 'DD.MM.YYYY', 'currency' => 'ETB',
                'status' => 'active',
                'week_start' => $school->week_start,
                'weekend_days' => $school->weekend_days ?? [],
            ]);
    }
}
