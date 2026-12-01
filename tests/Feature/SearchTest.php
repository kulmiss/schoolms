<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\DefaultRoles;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_finds_people_in_my_school_only(): void
    {
        [$mine, $other] = [$this->makeSchool(), $this->makeSchool()];
        $owner = $this->withRole($mine, DefaultRoles::OWNER);
        $this->memberOf($mine, User::factory()->create(['name' => 'Halima Noor']));
        $this->memberOf($other, User::factory()->create(['name' => 'Halima Other']));

        $groups = $this->actingAs($owner)->fromApp()->getJson('/api/v1/search?q=halima')->assertOk()->json('data');

        $this->assertSame('people', $groups[0]['group']);
        $this->assertSame(['Halima Noor'], array_column($groups[0]['items'], 'title'));
    }

    public function test_people_without_the_right_find_nothing(): void
    {
        $school = $this->makeSchool();
        $parent = $this->withRole($school, DefaultRoles::PARENT);
        $this->memberOf($school, User::factory()->create(['name' => 'Halima Noor']));

        $this->actingAs($parent)->fromApp()->getJson('/api/v1/search?q=halima')->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_too_short_or_wildcard_queries_return_nothing_special(): void
    {
        $school = $this->makeSchool();
        $owner = $this->withRole($school, DefaultRoles::OWNER);

        $this->actingAs($owner)->fromApp()->getJson('/api/v1/search?q=h')->assertExactJson(['data' => []]);
        $this->fromApp()->getJson('/api/v1/search?q=%25%25')->assertExactJson(['data' => []]);
    }
}
