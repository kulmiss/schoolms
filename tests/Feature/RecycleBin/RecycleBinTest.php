<?php

declare(strict_types=1);

namespace Tests\Feature\RecycleBin;

use App\Access\DefaultRoles;
use App\Access\RoleManager;
use App\Models\ActivityEntry;
use App\Models\Branch;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use LogicException;
use Tests\TestCase;

final class RecycleBinTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool(['plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->inSchool($this->school, fn () => Branch::factory()->create(['is_main' => true, 'code' => 'MAIN']));
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
    }

    private function archivedBranch(string $code = 'NORTH', ?int $daysAgo = null): string
    {
        $id = $this->actingAs($this->owner)->fromApp()
            ->postJson('/api/v1/branches', ['name' => ucfirst(strtolower($code)), 'code' => $code])->assertCreated()->json('id');
        $this->fromApp()->deleteJson("/api/v1/branches/$id")->assertOk();

        if ($daysAgo !== null) {
            $this->inSchool($this->school, fn () => Branch::query()->withTrashed()->where('ulid', $id)->firstOrFail()
                ->forceFill(['deleted_at' => now()->subDays($daysAgo)])->saveQuietly());
        }

        return (string) $id;
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWithCustomRole(array $permissions): User
    {
        $user = $this->memberOf($this->school);
        $this->inSchool($this->school, function () use ($user, $permissions): void {
            $role = Role::factory()->create(['permissions' => $permissions, 'field_access' => []]);
            $membership = Membership::query()->where('user_id', $user->id)->firstOrFail();
            app(RoleManager::class)->give($membership, $role);
        });

        return $user;
    }

    public function test_an_archived_branch_shows_in_the_bin_with_who_and_when(): void
    {
        $this->travelTo(now()->startOfMinute());
        $id = $this->archivedBranch();

        $kinds = $this->fromApp()->getJson('/api/v1/recycle-bin')->assertOk()->assertJsonPath('keep_days', 30)->json('data');
        // Core kinds first; modules add their own after them.
        $this->assertSame(['key' => 'branch', 'label' => 'Branches', 'count' => 1], $kinds[0]);
        $this->assertSame(['key' => 'role', 'label' => 'Roles', 'count' => 0], $kinds[1]);
        $this->assertNotContains('invitation', array_column($kinds, 'key'));
        foreach ($kinds as $kind) {
            $this->assertStringStartsNotWith('recycle.types.', $kind['label'], 'Every kind has a display name.');
        }

        $this->fromApp()->getJson('/api/v1/recycle-bin/branch')->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.label', 'North')
            ->assertJsonPath('data.0.deleted_by', $this->owner->name)
            ->assertJsonPath('data.0.deleted_at', now()->toIso8601ZuluString())
            ->assertJsonPath('data.0.purge_on', now()->addDays(30)->toIso8601ZuluString())
            ->assertJsonPath('data.0.can_restore', true)
            ->assertJsonPath('data.0.can_delete_forever', true)
            ->assertJsonPath('meta.total', 1);

        $this->assertSame($this->owner->id, $this->inSchool($this->school, fn () => Branch::query()->withTrashed()->where('ulid', $id)->value('deleted_by')));
    }

    public function test_restore_brings_it_back_and_is_logged(): void
    {
        $id = $this->archivedBranch();

        $this->fromApp()->postJson("/api/v1/recycle-bin/branch/$id/restore")->assertOk();

        $this->assertContains($id, array_column($this->fromApp()->getJson('/api/v1/branches')->json('data'), 'id'));
        $this->fromApp()->getJson('/api/v1/recycle-bin/branch')->assertJsonPath('meta.total', 0);
        $this->assertNull($this->inSchool($this->school, fn () => Branch::query()->where('ulid', $id)->value('deleted_by')));

        $actions = $this->inSchool($this->school, fn () => ActivityEntry::query()->where('subject_id', $id)->orderBy('seq')->pluck('action')->all());
        $this->assertSame(['branch.created', 'branch.archived', 'branch.restored'], $actions);

        // Restoring twice: it is no longer in the bin.
        $this->fromApp()->postJson("/api/v1/recycle-bin/branch/$id/restore")->assertNotFound();
    }

    public function test_restore_respects_the_plan_limit(): void
    {
        $id = $this->archivedBranch('NORTH');
        $this->fromApp()->postJson('/api/v1/branches', ['name' => 'South', 'code' => 'SOUTH'])->assertCreated();
        $this->fromApp()->postJson('/api/v1/branches', ['name' => 'East', 'code' => 'EAST'])->assertCreated();

        $this->fromApp()->postJson("/api/v1/recycle-bin/branch/$id/restore")->assertStatus(402);
        $this->fromApp()->getJson('/api/v1/recycle-bin/branch')->assertJsonPath('meta.total', 1);
    }

    public function test_nobody_climbs_above_their_rights_by_restoring_a_role(): void
    {
        $roleId = $this->actingAs($this->owner)->fromApp()
            ->postJson('/api/v1/roles', ['name' => 'Powerful', 'permissions' => ['members.manage'], 'field_access' => []])->json('id');
        $this->fromApp()->deleteJson("/api/v1/roles/$roleId")->assertOk();

        $manager = $this->userWithCustomRole(['recycle.view', 'recycle.restore', 'roles.manage']);
        $this->switchTo($manager)->fromApp()->postJson("/api/v1/recycle-bin/role/$roleId/restore")->assertForbidden();

        $this->switchTo($this->owner)->fromApp()->postJson("/api/v1/recycle-bin/role/$roleId/restore")->assertOk();
    }

    public function test_restore_needs_both_the_restore_right_and_the_right_for_that_kind(): void
    {
        $id = $this->archivedBranch();

        // Vice principal: may look, may not restore.
        $vice = $this->withRole($this->school, DefaultRoles::VICE_PRINCIPAL);
        $this->switchTo($vice)->fromApp()->getJson('/api/v1/recycle-bin/branch')->assertOk()->assertJsonPath('data.0.can_restore', false);
        $this->fromApp()->postJson("/api/v1/recycle-bin/branch/$id/restore")->assertForbidden();

        // Registrar: may restore in general, but does not manage branches.
        $registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR);
        $this->switchTo($registrar)->fromApp()->postJson("/api/v1/recycle-bin/branch/$id/restore")->assertForbidden();

        // Teacher: no access to the bin at all.
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->switchTo($teacher)->fromApp()->getJson('/api/v1/recycle-bin')->assertForbidden();
        $this->fromApp()->getJson('/api/v1/recycle-bin/branch')->assertForbidden();
    }

    public function test_only_the_owner_deletes_forever_and_must_type_confirm(): void
    {
        $id = $this->archivedBranch();

        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $this->switchTo($principal)->fromApp()->deleteJson("/api/v1/recycle-bin/branch/$id", ['confirm' => 'CONFIRM'])->assertForbidden();

        $this->switchTo($this->owner);
        $this->fromApp()->deleteJson("/api/v1/recycle-bin/branch/$id")->assertStatus(422);
        $this->fromApp()->deleteJson("/api/v1/recycle-bin/branch/$id", ['confirm' => 'confirm'])->assertStatus(422)
            ->assertJsonPath('errors.confirm.0', 'Type CONFIRM to delete forever.');
        $this->fromApp()->deleteJson("/api/v1/recycle-bin/branch/$id", ['confirm' => 'CONFIRMED'])->assertStatus(422);

        $this->fromApp()->deleteJson("/api/v1/recycle-bin/branch/$id", ['confirm' => 'CONFIRM'])->assertOk();

        $this->assertFalse($this->inSchool($this->school, fn () => Branch::query()->withTrashed()->where('ulid', $id)->exists()));
        $this->assertSame(1, $this->inSchool($this->school, fn () => ActivityEntry::query()->where('subject_id', $id)->where('action', 'branch.deleted')->count()));
    }

    public function test_active_rows_cannot_be_restored_or_deleted_through_the_bin(): void
    {
        $main = $this->inSchool($this->school, fn () => Branch::query()->where('is_main', true)->value('ulid'));

        $this->actingAs($this->owner)->fromApp()->postJson("/api/v1/recycle-bin/branch/$main/restore")->assertNotFound();
        $this->fromApp()->deleteJson("/api/v1/recycle-bin/branch/$main", ['confirm' => 'CONFIRM'])->assertNotFound();
        $this->assertTrue($this->inSchool($this->school, fn () => Branch::query()->where('ulid', $main)->exists()));
    }

    public function test_another_schools_bin_is_invisible(): void
    {
        $id = $this->archivedBranch();

        $other = $this->makeSchool(['plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $otherOwner = $this->withRole($other, DefaultRoles::OWNER);

        $this->switchTo($otherOwner)->fromApp()->getJson('/api/v1/recycle-bin/branch')->assertOk()->assertJsonPath('meta.total', 0);
        $this->fromApp()->postJson("/api/v1/recycle-bin/branch/$id/restore")->assertNotFound();
        $this->fromApp()->deleteJson("/api/v1/recycle-bin/branch/$id", ['confirm' => 'CONFIRM'])->assertNotFound();
        $this->assertTrue($this->inSchool($this->school, fn () => Branch::query()->withTrashed()->where('ulid', $id)->exists()));
    }

    public function test_unknown_and_hidden_kinds_are_not_found(): void
    {
        Notification::fake();
        $this->actingAs($this->owner)->fromApp()->getJson('/api/v1/recycle-bin/payment')->assertNotFound();

        // Cancelled invitations are purged later, but never listed.
        $id = $this->fromApp()->postJson('/api/v1/invitations', ['name' => 'H', 'email' => 'h@example.com', 'role' => 'teacher'])->json('id');
        $this->fromApp()->deleteJson("/api/v1/invitations/$id")->assertOk();
        $this->fromApp()->getJson('/api/v1/recycle-bin/invitation')->assertNotFound();
        $this->fromApp()->postJson("/api/v1/recycle-bin/invitation/$id/restore")->assertNotFound();
    }

    public function test_after_30_days_items_leave_the_list_and_the_nightly_purge_deletes_them(): void
    {
        Notification::fake();
        $old = $this->archivedBranch('OLD', daysAgo: 31);
        $edge = $this->archivedBranch('EDGE', daysAgo: 30);
        $recent = $this->archivedBranch('NEW', daysAgo: 29);
        $invitation = $this->fromApp()->postJson('/api/v1/invitations', ['name' => 'H', 'email' => 'h@example.com', 'role' => 'teacher'])->json('id');
        $this->fromApp()->deleteJson("/api/v1/invitations/$invitation")->assertOk();
        $this->inSchool($this->school, fn () => Invitation::query()->withTrashed()->where('ulid', $invitation)->firstOrFail()
            ->forceFill(['deleted_at' => now()->subDays(40)])->saveQuietly());

        $listed = array_column($this->fromApp()->getJson('/api/v1/recycle-bin/branch')->json('data'), 'id');
        $this->assertSame([$recent], $listed);

        // The nightly job runs with nobody signed in.
        $this->app['auth']->forgetGuards();
        $this->artisan('recycle-bin:purge')->expectsOutput('Purged 3 item(s).')->assertSuccessful();

        $left = $this->inSchool($this->school, fn () => Branch::query()->onlyTrashed()->pluck('ulid')->all());
        $this->assertSame([$recent], $left);
        $this->assertFalse($this->inSchool($this->school, fn () => Invitation::query()->withTrashed()->where('ulid', $invitation)->exists()));

        $purges = $this->inSchool($this->school, fn () => ActivityEntry::query()->whereIn('subject_id', [$old, $edge])->where('action', 'branch.deleted')->get());
        $this->assertCount(2, $purges);
        $this->assertNull($purges->first()?->actor_user_id);
    }

    public function test_protected_kinds_are_never_purged_and_never_deleted_forever(): void
    {
        $id = $this->archivedBranch('KEEP', daysAgo: 400);

        $bin = new RecycleBin;
        $bin->register(new RecycleType(key: 'branch', model: Branch::class, label: 'recycle.types.branch', managePermission: 'branches.manage', protected: true));
        $this->app->instance(RecycleBin::class, $bin);

        $this->artisan('recycle-bin:purge')->expectsOutput('Purged 0 item(s).')->assertSuccessful();

        $this->fromApp()->getJson('/api/v1/recycle-bin/branch')->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.purge_on', null)
            ->assertJsonPath('data.0.can_delete_forever', false);
        $this->fromApp()->deleteJson("/api/v1/recycle-bin/branch/$id", ['confirm' => 'CONFIRM'])->assertForbidden();
        $this->assertTrue($this->inSchool($this->school, fn () => Branch::query()->withTrashed()->where('ulid', $id)->exists()));
    }

    public function test_only_recyclable_models_can_be_registered_once(): void
    {
        $bin = new RecycleBin;
        $bin->register(new RecycleType(key: 'branch', model: Branch::class, label: 'x', managePermission: 'branches.manage'));

        try {
            $bin->register(new RecycleType(key: 'branch', model: Role::class, label: 'x', managePermission: 'roles.manage'));
            $this->fail('A second "branch" type was accepted.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(LogicException::class);
        new RecycleType(key: 'member', model: Membership::class, label: 'x', managePermission: 'members.manage');
    }
}
