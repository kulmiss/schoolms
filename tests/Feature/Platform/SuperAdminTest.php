<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Models\ActivityEntry;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\PlatformAuditEntry;
use App\Models\School;
use App\Models\User;
use App\Modules\ModuleRegistry;
use App\Platform\PlatformAudit;
use App\Tenancy\AppendOnlyViolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $schoolOwner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(ModuleRegistry::class, new ModuleRegistry([base_path('tests/Fixtures/modules')]));
        $this->school = $this->makeSchool(['name' => 'Hillside', 'plan_id' => $this->planId('free')]);
        $this->inSchool($this->school, fn () => Branch::factory()->create(['is_main' => true, 'code' => 'MAIN']));
        $this->schoolOwner = $this->withRole($this->school, DefaultRoles::OWNER);
    }

    private function planId(string $key): int
    {
        return (int) Plan::query()->where('key', $key)->value('id');
    }

    private function staff(string $role, bool $twoFactor = true): User
    {
        return User::factory()->create(array_filter([
            'platform_role' => $role,
            'two_factor_secret' => $twoFactor ? 'JBSWY3DPEHPK3PXP' : null,
            'two_factor_confirmed_at' => $twoFactor ? now() : null,
        ], fn ($v) => $v !== null));
    }

    public function test_the_area_does_not_exist_for_other_people(): void
    {
        $urls = ['/api/v1/platform/overview', '/api/v1/platform/schools', '/api/v1/platform/plans', '/api/v1/platform/features', '/api/v1/platform/audit'];

        foreach ($urls as $url) {
            $this->getJson($url)->assertUnauthorized();
        }

        foreach ($urls as $url) {
            $this->actingAs($this->schoolOwner)->fromApp()->getJson($url)->assertNotFound();
        }
    }

    public function test_staff_must_turn_on_two_step_sign_in_first(): void
    {
        $this->actingAs($this->staff('owner', twoFactor: false))->fromApp()->getJson('/api/v1/platform/overview')
            ->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
    }

    public function test_each_platform_role_gets_only_its_rights(): void
    {
        $id = $this->school->ulid;
        $matrix = [
            'support' => ['view' => 200, 'plan' => 403, 'status' => 403, 'plans' => 403, 'features' => 403, 'audit' => 403],
            'billing' => ['view' => 200, 'plan' => 200, 'status' => 403, 'plans' => 403, 'features' => 403, 'audit' => 403],
            'owner' => ['view' => 200, 'plan' => 200, 'status' => 200, 'plans' => 200, 'features' => 200, 'audit' => 200],
        ];

        foreach ($matrix as $role => $expect) {
            $this->switchTo($this->staff($role))->fromApp();
            $this->getJson("/api/v1/platform/schools/$id")->assertStatus($expect['view']);
            $this->patchJson("/api/v1/platform/schools/$id", ['plan' => 'basic', 'reason' => 'Paid'])->assertStatus($expect['plan']);
            $this->patchJson("/api/v1/platform/schools/$id", ['status' => 'active', 'reason' => 'Check'])->assertStatus($expect['status']);
            $this->getJson('/api/v1/platform/plans')->assertStatus($expect['plans']);
            $this->getJson('/api/v1/platform/features')->assertStatus($expect['features']);
            $this->getJson('/api/v1/platform/audit')->assertStatus($expect['audit']);
        }
    }

    public function test_the_schools_list_searches_filters_and_counts_people(): void
    {
        $this->withRole($this->school, DefaultRoles::TEACHER);
        $other = $this->makeSchool(['name' => 'Riverside', 'plan_id' => $this->planId('pro')]);
        $this->makeSchool(['name' => 'Demo School', 'is_demo' => true]);

        $this->actingAs($this->staff('support'))->fromApp();
        $all = $this->getJson('/api/v1/platform/schools')->assertOk()->json('data');
        $hill = collect($all)->firstWhere('name', 'Hillside');
        $this->assertSame(2, $hill['people']);
        $this->assertSame('free', $hill['plan']['key']);
        $this->assertSame($this->schoolOwner->email, $hill['owner']['email']);

        $this->assertSame(['Riverside'], array_column($this->getJson('/api/v1/platform/schools?search=river')->json('data'), 'name'));
        $this->assertSame(['Riverside'], array_column($this->getJson('/api/v1/platform/schools?plan=pro')->json('data'), 'name'));
        $this->assertSame([$this->schoolOwner->email], array_column(array_column(
            $this->getJson('/api/v1/platform/schools?search='.urlencode((string) $this->schoolOwner->email))->json('data'), 'owner'), 'email'));
        $this->getJson('/api/v1/platform/schools?status=nonsense')->assertStatus(422);

        $overview = $this->getJson('/api/v1/platform/overview')->assertOk();
        $overview->assertJsonPath('schools', 2)->assertJsonPath('demo_schools', 1)->assertJsonPath('by_status.active', 2);
        $this->assertSame($other->ulid, $this->getJson('/api/v1/platform/schools?search=river')->json('data.0.id'));
    }

    public function test_changing_a_plan_needs_a_reason_and_is_logged_in_both_logs(): void
    {
        $owner = $this->staff('owner');
        $this->actingAs($owner)->fromApp();
        $id = $this->school->ulid;

        $this->patchJson("/api/v1/platform/schools/$id", ['plan' => 'pro'])->assertStatus(422);
        $this->patchJson("/api/v1/platform/schools/$id", ['plan' => 'gold', 'reason' => 'x x x'])->assertStatus(422);
        $this->patchJson("/api/v1/platform/schools/$id", ['plan' => 'pro', 'reason' => 'Paid for a year'])
            ->assertOk()->assertJsonPath('plan.key', 'pro');

        $this->assertSame($this->planId('pro'), $this->school->fresh()?->plan_id);

        $private = PlatformAuditEntry::query()->where('action', 'school.changed')->sole();
        $this->assertSame($owner->id, $private->actor_user_id);
        $this->assertSame($this->school->id, $private->target_school_id);
        $this->assertEquals(['old' => 'free', 'new' => 'pro'], $private->changes['plan']);
        $this->assertSame('Paid for a year', $private->changes['reason']['new']);

        // The school sees the change, made by "SchoolMS team" (not the staff member's name).
        $row = collect($this->switchTo($this->schoolOwner)->fromApp()->getJson('/api/v1/activity?type=school')->json('data'))
            ->firstWhere('action', 'school.updated');
        $this->assertSame('SchoolMS team', $row['actor']['name']);

        // Same value again: nothing changes, nothing is logged.
        $this->switchTo($owner)->fromApp()->patchJson("/api/v1/platform/schools/$id", ['plan' => 'pro', 'reason' => 'Again'])->assertOk();
        $this->assertSame(1, PlatformAuditEntry::query()->where('action', 'school.changed')->count());
    }

    public function test_a_suspended_school_is_closed_and_a_read_only_school_can_only_be_read(): void
    {
        $id = $this->school->ulid;
        $owner = $this->staff('owner');

        $this->actingAs($owner)->fromApp()->patchJson("/api/v1/platform/schools/$id", ['status' => 'read_only', 'reason' => 'Unpaid'])->assertOk();
        $this->switchTo($this->schoolOwner)->fromApp();
        $this->getJson('/api/v1/branches')->assertOk();
        $this->getJson('/api/v1/auth/session')->assertOk()->assertJsonPath('me.school.status', 'read_only');
        $this->postJson('/api/v1/branches', ['name' => 'North', 'code' => 'N'])
            ->assertForbidden()->assertJsonPath('code', 'school_read_only');
        // Signing out still works.
        $this->postJson('/api/v1/auth/logout')->assertOk();

        $this->switchTo($owner)->fromApp()->patchJson("/api/v1/platform/schools/$id", ['status' => 'suspended', 'reason' => 'Abuse'])->assertOk();
        $this->switchTo($this->schoolOwner)->fromApp()->getJson('/api/v1/branches')
            ->assertForbidden()->assertJsonPath('code', 'school_suspended');

        $this->switchTo($owner)->fromApp()->patchJson("/api/v1/platform/schools/$id", ['status' => 'active', 'reason' => 'Sorted'])->assertOk();
        $this->switchTo($this->schoolOwner)->fromApp()->getJson('/api/v1/branches')->assertOk();

        // Closing is final (D170): nothing can change a closed school any more.
        $this->switchTo($owner)->fromApp()->patchJson("/api/v1/platform/schools/$id", ['status' => 'closed', 'reason' => 'Bye'])->assertOk();
        $this->patchJson("/api/v1/platform/schools/$id", ['status' => 'active', 'reason' => 'Back'])->assertStatus(409);
        $this->switchTo($this->schoolOwner)->fromApp()->getJson('/api/v1/branches')->assertForbidden();
    }

    public function test_plans_limits_are_edited_and_logged(): void
    {
        $this->actingAs($this->staff('owner'))->fromApp();

        $free = collect($this->getJson('/api/v1/platform/plans')->assertOk()->json('data'))->firstWhere('key', 'free');
        $this->assertSame(1, $free['schools']);

        $this->patchJson('/api/v1/platform/plans/free', ['max_branches' => 2])->assertOk()->assertJsonPath('max_branches', 2);
        $this->patchJson('/api/v1/platform/plans/free', ['max_branches' => 0])->assertStatus(422);
        $this->patchJson('/api/v1/platform/plans/free', ['is_active' => false])->assertStatus(422);
        $this->patchJson('/api/v1/platform/plans/nothing', ['max_branches' => 2])->assertNotFound();

        $entry = PlatformAuditEntry::query()->where('action', 'plan.changed')->sole();
        $this->assertEquals(['new' => 2, 'old' => 1], $entry->changes['max_branches']);

        // The new limit works at once.
        $this->switchTo($this->schoolOwner)->fromApp()->postJson('/api/v1/branches', ['name' => 'North', 'code' => 'N'])->assertCreated();
    }

    public function test_switches_for_all_schools_per_plan_and_per_school(): void
    {
        $features = app(Features::class);
        $this->actingAs($this->staff('owner'))->fromApp();

        $items = collect($this->getJson('/api/v1/platform/features')->assertOk()->json('items'));
        $this->assertNotNull($items->firstWhere('key', 'alpha'));
        $wasOn = $features->enabled('alpha', $this->school);

        $this->putJson('/api/v1/platform/features', ['scope' => 'global', 'key' => 'alpha', 'enabled' => false])->assertOk();
        $this->assertFalse(app(Features::class)->enabled('alpha', $this->school));
        $this->putJson('/api/v1/platform/features', ['scope' => 'global', 'key' => 'alpha', 'enabled' => null])->assertOk();
        $this->assertSame($wasOn, app(Features::class)->enabled('alpha', $this->school));

        $this->putJson('/api/v1/platform/features', ['scope' => 'plan', 'plan' => 'free', 'key' => 'alpha', 'enabled' => true])->assertOk();
        $this->assertTrue(app(Features::class)->enabled('alpha', $this->school));

        $id = $this->school->ulid;
        $this->putJson("/api/v1/platform/schools/$id/features", ['key' => 'alpha', 'enabled' => false])->assertOk()->assertJsonPath('enabled', false);
        $detail = collect($this->getJson("/api/v1/platform/schools/$id")->json('features'))->firstWhere('key', 'alpha');
        $this->assertSame(['key' => 'alpha', 'core' => false, 'module' => $detail['module'], 'enabled' => false, 'school_switch' => false], $detail);

        $this->putJson('/api/v1/platform/features', ['scope' => 'global', 'key' => 'nope', 'enabled' => true])->assertStatus(422);
        $this->putJson('/api/v1/platform/features', ['scope' => 'plan', 'key' => 'alpha', 'enabled' => true])->assertStatus(422);
        $this->putJson("/api/v1/platform/schools/$id/features", ['key' => 'alpha.nope', 'enabled' => true])->assertStatus(422);

        $this->assertSame(4, PlatformAuditEntry::query()->where('action', 'like', '%feature%')->count());
    }

    public function test_the_private_log_is_for_the_owner_and_shows_tampering(): void
    {
        $owner = $this->staff('owner');
        $this->actingAs($owner)->fromApp();
        $this->patchJson('/api/v1/platform/plans/free', ['max_branches' => 3])->assertOk();
        $this->patchJson('/api/v1/platform/plans/free', ['max_branches' => 4])->assertOk();

        $rows = $this->getJson('/api/v1/platform/audit')->assertOk()->json('data');
        $this->assertSame([2, 1], array_column($rows, 'id'));
        $this->assertSame($owner->name, $rows[0]['actor']['name']);
        $this->postJson('/api/v1/platform/audit/verify')->assertOk()->assertJsonPath('ok', true)->assertJsonPath('checked', 2);

        DB::table('platform_audit_log')->where('seq', 1)->update(['subject_label' => 'Changed']);
        $this->postJson('/api/v1/platform/audit/verify')->assertOk()->assertJsonPath('problem', 'hash')->assertJsonPath('broken_at', 1);

        DB::table('platform_audit_log')->where('seq', 1)->delete();
        $this->postJson('/api/v1/platform/audit/verify')->assertJsonPath('problem', 'gap');
    }

    public function test_removing_the_newest_private_row_is_detected_and_rows_cannot_be_changed(): void
    {
        $audit = app(PlatformAudit::class);
        $audit->record('test.one');
        $last = $audit->record('test.two');

        foreach ([
            fn () => $last->forceFill(['action' => 'x'])->save(),
            fn () => $last->delete(),
            fn () => PlatformAuditEntry::query()->update(['action' => 'x']),
            fn () => PlatformAuditEntry::query()->delete(),
            fn () => PlatformAuditEntry::query()->insert(['action' => 'x']),
        ] as $i => $attempt) {
            try {
                $attempt();
                $this->fail("Attempt $i changed the private log.");
            } catch (AppendOnlyViolation) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertTrue($audit->verify()->ok());
        DB::table('platform_audit_log')->where('id', $last->id)->delete();
        $this->assertSame('head', $audit->verify()->problem);
    }

    public function test_deleting_a_person_never_breaks_either_log(): void
    {
        $owner = $this->staff('owner');
        $this->actingAs($owner)->fromApp()->patchJson('/api/v1/platform/plans/free', ['max_branches' => 3])->assertOk();
        $this->switchTo($this->schoolOwner)->fromApp()->postJson('/api/v1/branches', ['name' => 'North', 'code' => 'N'])->assertCreated();

        $this->app['auth']->forgetGuards();
        $owner->delete();
        $this->schoolOwner->delete();

        $this->assertTrue(app(PlatformAudit::class)->verify()->ok());
        $this->artisan('activity:verify', ['school' => $this->school->code])->assertSuccessful();
        // The row still names the (deleted) person's id: nothing in the log was changed.
        $this->assertNotNull($this->inSchool($this->school, fn () => ActivityEntry::query()
            ->where('action', 'branch.created')->where('subject_label', 'North')->value('actor_user_id')));
    }

    public function test_the_grant_command_gives_and_removes_access_and_logs_it(): void
    {
        $person = User::factory()->create(['email' => 'helper@example.com']);

        $this->artisan('platform:grant', ['email' => 'nobody@example.com', 'role' => 'owner'])->assertFailed();
        $this->artisan('platform:grant', ['email' => 'helper@example.com', 'role' => 'king'])->assertFailed();
        $this->artisan('platform:grant', ['email' => 'Helper@Example.com', 'role' => 'support'])
            ->expectsOutput('helper@example.com is now platform support.')
            ->expectsOutput('They must turn on 2-step sign-in before Super Admin opens for them.')
            ->assertSuccessful();
        $this->assertSame('support', $person->fresh()?->platform_role);

        $this->artisan('platform:grant', ['email' => 'helper@example.com', '--revoke' => true])->assertSuccessful();
        $this->assertNull($person->fresh()?->platform_role);

        $this->assertSame(2, PlatformAuditEntry::query()->where('action', 'staff.role_changed')->count());
        $this->assertNull(PlatformAuditEntry::query()->first()?->actor_user_id);
    }
}
