<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Http\Middleware\SetSchoolContext;
use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class SetSchoolContextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['api', 'school'])->get('/api/_test/school', fn () => [
            'school' => app(CurrentSchool::class)->get()?->ulid,
        ]);
    }

    public function test_guests_get_no_school(): void
    {
        $this->getJson('/api/_test/school')->assertOk()->assertExactJson(['school' => null]);
    }

    public function test_a_user_with_one_school_gets_it_automatically(): void
    {
        $school = $this->makeSchool();
        $user = $this->memberOf($school);

        $this->actingAs($user)->getJson('/api/_test/school')->assertExactJson(['school' => $school->ulid]);
    }

    public function test_a_user_with_several_schools_must_choose(): void
    {
        [$a, $b] = [$this->makeSchool(), $this->makeSchool()];
        $user = $this->memberOf($a);
        $this->memberOf($b, $user);

        $this->actingAs($user)->getJson('/api/_test/school')->assertExactJson(['school' => null]);
        $this->actingAs($user)
            ->getJson('/api/_test/school', [SetSchoolContext::HEADER => $b->ulid])
            ->assertExactJson(['school' => $b->ulid]);
    }

    public function test_choosing_a_school_you_do_not_belong_to_is_forbidden(): void
    {
        [$mine, $other] = [$this->makeSchool(), $this->makeSchool()];
        $user = $this->memberOf($mine);

        $this->actingAs($user)
            ->getJson('/api/_test/school', [SetSchoolContext::HEADER => $other->ulid])
            ->assertForbidden();
    }

    public function test_suspended_memberships_do_not_count(): void
    {
        $school = $this->makeSchool();
        $user = $this->memberOf($school, null, Membership::STATUS_SUSPENDED);

        $this->actingAs($user)
            ->getJson('/api/_test/school', [SetSchoolContext::HEADER => $school->ulid])
            ->assertForbidden();
    }

    public function test_closed_schools_do_not_count(): void
    {
        $school = $this->makeSchool(['status' => School::STATUS_CLOSED]);
        $user = $this->memberOf($school);

        $this->actingAs($user)->getJson('/api/_test/school')->assertExactJson(['school' => null]);
    }

    public function test_archived_memberships_do_not_count(): void
    {
        $school = $this->makeSchool();
        $user = $this->memberOf($school);
        $this->inSchool($school, fn () => Membership::query()->where('user_id', $user->id)->firstOrFail()->delete());

        $this->actingAs($user)->getJson('/api/_test/school')->assertExactJson(['school' => null]);
    }

    public function test_one_owner_can_own_only_one_school(): void
    {
        $owner = User::factory()->create();
        $this->makeSchool(['owner_id' => $owner->id]);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->makeSchool(['owner_id' => $owner->id]);
    }
}
