<?php

declare(strict_types=1);

namespace Tests\Feature\Schools;

use App\Access\DefaultRoles;
use App\Http\Middleware\EnforceStaffSecurity;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Settings\SchoolSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SchoolSettingsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool(['plan_id' => Plan::query()->where('key', 'free')->value('id')]);
        $this->inSchool($this->school, fn () => Branch::factory()->create(['is_main' => true, 'code' => 'MAIN']));
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
    }

    public function test_the_owner_updates_the_school_basics(): void
    {
        $this->actingAs($this->owner)->fromApp()->patchJson('/api/v1/school', [
            'name' => 'Hillside Primary', 'date_format' => 'YYYY-MM-DD', 'week_start' => 0, 'weekend_days' => [6, 5, 5],
        ])->assertStatus(422);

        $this->fromApp()->patchJson('/api/v1/school', [
            'name' => 'Hillside Primary', 'date_format' => 'YYYY-MM-DD', 'week_start' => 0, 'weekend_days' => [6, 5],
        ])->assertOk()->assertJsonPath('name', 'Hillside Primary')->assertJsonPath('weekend_days', [5, 6]);
    }

    public function test_settings_have_defaults_and_are_validated(): void
    {
        $this->actingAs($this->owner)->fromApp()->getJson('/api/v1/school')
            ->assertJsonPath('settings.students\\.id_mode', null);

        $settings = $this->actingAs($this->owner)->fromApp()->getJson('/api/v1/school')->json('settings');
        $this->assertSame('auto', $settings['students.id_mode']);
        $this->assertSame('{CODE}-{YYYY}-{SEQ:4}', $settings['students.id_format']);
        $this->assertFalse($settings['security.require_two_factor_staff']);

        $this->fromApp()->patchJson('/api/v1/school/settings', ['settings' => ['students.id_format' => 'ABC-{SEQ:4}']])->assertOk();
        $this->fromApp()->patchJson('/api/v1/school/settings', ['settings' => ['students.id_format' => 'ABC']])->assertStatus(422);
        $this->fromApp()->patchJson('/api/v1/school/settings', ['settings' => ['students.id_format' => '<script>{SEQ:4}']])->assertStatus(422);
        $this->fromApp()->patchJson('/api/v1/school/settings', ['settings' => ['security.staff_idle_minutes' => 7]])->assertStatus(422);
        $this->fromApp()->patchJson('/api/v1/school/settings', ['settings' => ['school.levels' => ['primary', 'university']]])->assertStatus(422);
        $this->fromApp()->patchJson('/api/v1/school/settings', ['settings' => ['made.up' => 1]])->assertStatus(422);
    }

    public function test_settings_belong_to_one_school(): void
    {
        $other = $this->makeSchool();
        $this->inSchool($this->school, fn () => app(SchoolSettings::class)->update(['security.staff_idle_minutes' => 30]));

        $this->assertSame(30, $this->inSchool($this->school, fn () => app(SchoolSettings::class)->int('security.staff_idle_minutes')));
        $this->assertSame(0, $this->inSchool($other, fn () => app(SchoolSettings::class)->int('security.staff_idle_minutes')));
    }

    public function test_setup_needs_at_least_one_level(): void
    {
        $this->actingAs($this->owner)->fromApp()->postJson('/api/v1/school/setup/complete')->assertStatus(422);

        $this->fromApp()->patchJson('/api/v1/school/settings', ['settings' => ['school.levels' => ['primary', 'secondary']]])->assertOk();
        $this->fromApp()->postJson('/api/v1/school/setup/complete')->assertOk()->assertJsonPath('setup_completed', true);
    }

    public function test_branches_follow_the_plan_limit(): void
    {
        $this->actingAs($this->owner)->fromApp()
            ->postJson('/api/v1/branches', ['name' => 'North', 'code' => 'north'])
            ->assertStatus(402);

        $this->school->forceFill(['plan_id' => Plan::query()->where('key', 'pro')->value('id')])->save();

        $id = $this->fromApp()->postJson('/api/v1/branches', ['name' => 'North', 'code' => 'north'])->assertCreated()->assertJsonPath('code', 'NORTH')->json('id');
        $this->fromApp()->postJson('/api/v1/branches', ['name' => 'Dup', 'code' => 'NORTH'])->assertStatus(422);
        $this->fromApp()->postJson('/api/v1/branches', ['name' => 'South', 'code' => 'SOUTH'])->assertCreated();
        $this->fromApp()->postJson('/api/v1/branches', ['name' => 'East', 'code' => 'EAST'])->assertStatus(402);

        $this->fromApp()->deleteJson("/api/v1/branches/$id")->assertOk();
        $main = $this->inSchool($this->school, fn () => Branch::query()->where('is_main', true)->value('ulid'));
        $this->fromApp()->deleteJson("/api/v1/branches/$main")->assertStatus(409);
    }

    public function test_a_branch_code_may_repeat_in_another_school(): void
    {
        $this->school->forceFill(['plan_id' => Plan::query()->where('key', 'pro')->value('id')])->save();
        $other = $this->makeSchool();
        $this->inSchool($other, fn () => Branch::factory()->create(['code' => 'NORTH']));

        $this->actingAs($this->owner)->fromApp()->postJson('/api/v1/branches', ['name' => 'North', 'code' => 'NORTH'])->assertCreated();
    }

    public function test_staff_must_turn_on_two_step_when_the_school_requires_it(): void
    {
        $this->inSchool($this->school, fn () => app(SchoolSettings::class)->update(['security.require_two_factor_staff' => true]));
        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $parent = $this->withRole($this->school, DefaultRoles::PARENT);

        $this->actingAs($principal)->fromApp()->getJson('/api/v1/members')
            ->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
        $this->fromApp()->getJson('/api/v1/auth/me')->assertOk();
        $this->fromApp()->postJson('/api/v1/auth/two-factor')->assertOk();

        $principal->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
        $this->switchTo($principal)->fromApp()->getJson('/api/v1/members')->assertOk();

        // Parents are never forced.
        $this->switchTo($parent)->fromApp()->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_idle_staff_are_signed_out_but_parents_are_not(): void
    {
        $this->inSchool($this->school, fn () => app(SchoolSettings::class)->update(['security.staff_idle_minutes' => 15]));
        User::query()->whereKey($this->owner->id)->update(['password' => bcrypt('owner-pass'), 'username' => 'owner.one']);
        $parent = $this->withRole($this->school, DefaultRoles::PARENT, User::factory()->create(['username' => 'parent.one', 'password' => 'parent-pass']));

        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'owner.one', 'password' => 'owner-pass'])->assertOk();
        $this->fromApp()->getJson('/api/v1/auth/me')->assertOk();

        $this->travel(10)->minutes();
        $this->fromApp()->getJson('/api/v1/auth/me')->assertOk();

        $this->travel(16)->minutes();
        $this->fromApp()->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('code', 'idle_timeout');
        $this->assertGuest('web');

        $this->app['auth']->forgetGuards();
        $this->fromApp()->postJson('/api/v1/auth/login', ['login' => 'parent.one', 'password' => 'parent-pass'])->assertOk();
        $this->fromApp()->getJson('/api/v1/auth/me')->assertOk();
        $this->travel(3)->hours();
        $this->fromApp()->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.id', $parent->ulid);
        $this->assertNull(session(EnforceStaffSecurity::LAST_SEEN_KEY));
    }
}
