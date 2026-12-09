<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Access\DefaultRoles;
use App\Invitations\InvitationNotification;
use App\Models\Membership;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

final class SchoolAdminApiTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool(['name' => 'Hillside School']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
    }

    private function roleId(string $key): string
    {
        return (string) $this->inSchool($this->school, fn () => Role::query()->where('key', $key)->value('ulid'));
    }

    private function membershipOf(User $user): Membership
    {
        return $this->inSchool($this->school, fn () => Membership::query()->where('user_id', $user->id)->firstOrFail());
    }

    public function test_me_includes_my_rights_in_the_chosen_school(): void
    {
        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);

        $fields = $this->actingAs($principal)->fromApp()->getJson('/api/v1/auth/me')
            ->assertJsonPath('access.is_owner', false)
            ->assertJsonPath('access.roles', ['principal'])
            ->json('access.fields');
        // Core field rights plus what the Students and Staff modules give principals (bank details stay hidden).
        $this->assertSame([
            'member.contact' => 'view',
            'staff.bank' => 'hidden',
            'staff.documents' => 'view',
            'staff.personal' => 'view',
            'students.contact' => 'view',
            'students.documents' => 'edit',
            'students.identity' => 'view',
            'students.medical' => 'edit',
        ], $fields);

        $this->switchTo($this->owner)->fromApp()->getJson('/api/v1/auth/me')->assertJsonPath('access.is_owner', true);
    }

    public function test_the_owner_creates_edits_and_deletes_a_custom_role(): void
    {
        $id = $this->actingAs($this->owner)->fromApp()->postJson('/api/v1/roles', [
            'name' => 'Librarian', 'permissions' => ['members.view'], 'field_access' => ['member.contact' => 'view'],
        ])->assertCreated()->json('id');

        $this->fromApp()->putJson("/api/v1/roles/$id", [
            'name' => 'Head Librarian', 'permissions' => [], 'field_access' => [],
        ])->assertOk()->assertJsonPath('name', 'Head Librarian');

        $this->fromApp()->deleteJson("/api/v1/roles/$id")->assertOk();
        $this->assertNull($this->inSchool($this->school, fn () => Role::query()->where('ulid', $id)->first()));
    }

    public function test_unknown_permissions_and_fields_are_refused(): void
    {
        $this->actingAs($this->owner)->fromApp()->postJson('/api/v1/roles', [
            'name' => 'X', 'permissions' => ['steal.money'], 'field_access' => [],
        ])->assertStatus(422);

        $this->fromApp()->postJson('/api/v1/roles', [
            'name' => 'X', 'permissions' => [], 'field_access' => ['secret.field' => 'view'],
        ])->assertStatus(422);

        $this->fromApp()->postJson('/api/v1/roles', [
            'name' => 'X', 'permissions' => [], 'field_access' => ['member.contact' => 'superpower'],
        ])->assertStatus(422);
    }

    public function test_prebuilt_and_owner_roles_are_protected(): void
    {
        $this->actingAs($this->owner)->fromApp()->deleteJson('/api/v1/roles/'.$this->roleId('teacher'))->assertForbidden();
        $this->fromApp()->putJson('/api/v1/roles/'.$this->roleId('owner'), [
            'name' => 'X', 'permissions' => [], 'field_access' => [],
        ])->assertForbidden();
    }

    public function test_a_role_in_use_cannot_be_deleted(): void
    {
        $role = $this->inSchool($this->school, fn () => Role::factory()->create());
        $member = $this->memberOf($this->school);
        $this->actingAs($this->owner)->fromApp()->putJson('/api/v1/members/'.$this->membershipOf($member)->ulid.'/roles', [
            'roles' => [['role' => $role->ulid]],
        ])->assertOk();

        $this->fromApp()->deleteJson('/api/v1/roles/'.$role->ulid)->assertStatus(409);
    }

    public function test_nobody_can_give_rights_they_do_not_have(): void
    {
        // A custom role that may manage roles, but has no other rights.
        $manager = $this->memberOf($this->school);
        $role = $this->inSchool($this->school, fn () => Role::factory()->create(['permissions' => ['roles.manage', 'members.manage']]));
        $this->actingAs($this->owner)->fromApp()->putJson('/api/v1/members/'.$this->membershipOf($manager)->ulid.'/roles', [
            'roles' => [['role' => $role->ulid]],
        ])->assertOk();

        $this->switchTo($manager)->fromApp()->postJson('/api/v1/roles', [
            'name' => 'Super', 'permissions' => ['school.settings.manage'], 'field_access' => [],
        ])->assertForbidden();

        $victim = $this->memberOf($this->school);
        $this->fromApp()->putJson('/api/v1/members/'.$this->membershipOf($victim)->ulid.'/roles', [
            'roles' => [['role' => $this->roleId('principal')]],
        ])->assertForbidden();

        $this->fromApp()->putJson('/api/v1/members/'.$this->membershipOf($this->owner)->ulid.'/roles', [
            'roles' => [],
        ])->assertForbidden();
    }

    public function test_the_owner_role_cannot_be_given(): void
    {
        $member = $this->memberOf($this->school);

        $this->actingAs($this->owner)->fromApp()->putJson('/api/v1/members/'.$this->membershipOf($member)->ulid.'/roles', [
            'roles' => [['role' => $this->roleId('owner')]],
        ])->assertForbidden();
    }

    public function test_roles_from_another_school_cannot_be_used(): void
    {
        $other = $this->makeSchool();
        $foreignRole = $this->inSchool($other, fn () => Role::query()->where('key', 'principal')->value('ulid'));
        $member = $this->memberOf($this->school);

        $this->actingAs($this->owner)->fromApp()->putJson('/api/v1/members/'.$this->membershipOf($member)->ulid.'/roles', [
            'roles' => [['role' => $foreignRole]],
        ])->assertStatus(422);
    }

    public function test_members_of_another_school_cannot_be_found(): void
    {
        $other = $this->makeSchool();
        $stranger = $this->memberOf($other);
        $foreignMembership = $this->inSchool($other, fn () => Membership::query()->where('user_id', $stranger->id)->value('ulid'));

        $this->actingAs($this->owner)->fromApp()
            ->patchJson("/api/v1/members/$foreignMembership/status", ['status' => 'suspended'])
            ->assertNotFound();
    }

    public function test_contact_details_follow_field_access(): void
    {
        $this->memberOf($this->school, User::factory()->create(['email' => 'p@example.com', 'name' => 'Parent One']));
        $viewer = $this->memberOf($this->school);
        $role = $this->inSchool($this->school, fn () => Role::factory()->create(['permissions' => ['members.view']]));
        $this->actingAs($this->owner)->fromApp()->putJson('/api/v1/members/'.$this->membershipOf($viewer)->ulid.'/roles', [
            'roles' => [['role' => $role->ulid]],
        ])->assertOk();

        $rows = $this->switchTo($viewer)->fromApp()->getJson('/api/v1/members?search=Parent')->assertOk()->json('data');
        $this->assertSame('Parent One', $rows[0]['name']);
        $this->assertNull($rows[0]['email'], 'Hidden without member.contact.');

        $rows = $this->switchTo($this->owner)->fromApp()->getJson('/api/v1/members?search=Parent')->json('data');
        $this->assertSame('p@example.com', $rows[0]['email']);
    }

    public function test_suspending_a_member_blocks_them(): void
    {
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $id = $this->membershipOf($teacher)->ulid;

        $this->actingAs($this->owner)->fromApp()->patchJson("/api/v1/members/$id/status", ['status' => 'suspended'])->assertOk();
        $this->fromApp()->patchJson('/api/v1/members/'.$this->membershipOf($this->owner)->ulid.'/status', ['status' => 'suspended'])->assertForbidden();

        $this->switchTo($teacher)->fromApp()->getJson('/api/v1/auth/me')->assertJsonPath('current_school', null);
    }

    public function test_staff_invite_people_and_the_role_is_given_on_accept(): void
    {
        Notification::fake();
        $registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR);

        $response = $this->actingAs($registrar)->fromApp()->postJson('/api/v1/invitations', [
            'name' => 'New Teacher', 'email' => 'new.teacher@example.com', 'role' => 'teacher',
        ])->assertCreated();

        Notification::assertSentOnDemand(InvitationNotification::class, fn (InvitationNotification $n) => $n->schoolName === 'Hillside School');
        $this->app['auth']->forgetGuards();
        $this->fromApp()->postJson('/api/v1/auth/logout');

        $this->fromApp()->postJson('/api/v1/invitations/accept', [
            'invitation' => $response->json('code'), 'name' => 'New Teacher',
            'password' => 'good-password', 'password_confirmation' => 'good-password',
        ])->assertOk()->assertJsonPath('access.roles', ['teacher']);
    }

    public function test_inviting_with_a_role_above_yourself_is_refused(): void
    {
        $registrar = $this->withRole($this->school, DefaultRoles::REGISTRAR);

        $this->actingAs($registrar)->fromApp()->postJson('/api/v1/invitations', [
            'name' => 'X', 'email' => 'x@example.com', 'role' => 'principal',
        ])->assertForbidden();

        $this->fromApp()->postJson('/api/v1/invitations', ['name' => 'X', 'role' => 'owner'])->assertStatus(422);
        $this->fromApp()->postJson('/api/v1/invitations', ['name' => 'X', 'role' => 'teacher', 'phone' => '0700'])->assertStatus(422);
    }

    public function test_a_teacher_can_unlock_a_locked_pin(): void
    {
        $student = $this->withRole($this->school, DefaultRoles::STUDENT, User::factory()->create(['username' => 'kid.one', 'pin_hash' => Hash::make('123456')]));
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);

        for ($i = 0; $i < 5; $i++) {
            $this->fromApp()->postJson('/api/v1/auth/pin-login', ['username' => 'kid.one', 'pin' => '000000']);
        }
        $this->assertTrue(RateLimiter::tooManyAttempts('pin:kid.one', 5));

        $this->actingAs($teacher)->fromApp()->postJson('/api/v1/members/'.$this->membershipOf($student)->ulid.'/unlock-pin')->assertOk();

        $this->assertFalse(RateLimiter::tooManyAttempts('pin:kid.one', 5));
    }

    public function test_choosing_no_school_gives_a_clear_403_not_an_error(): void
    {
        $this->memberOf($this->makeSchool(), $this->owner);

        $this->actingAs($this->owner)->fromApp()->getJson('/api/v1/roles')
            ->assertForbidden();
    }

    public function test_the_staff_filter_lists_only_active_staff(): void
    {
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $parent = $this->withRole($this->school, DefaultRoles::PARENT);
        $suspended = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->inSchool($this->school, fn () => Membership::query()->where('user_id', $suspended->id)->update(['status' => Membership::STATUS_SUSPENDED]));

        $names = array_column($this->actingAs($this->owner)->fromApp()->getJson('/api/v1/members?staff=1&per_page=200')->assertOk()->json('data'), 'name');

        $this->assertContains($teacher->name, $names);
        $this->assertContains($this->owner->name, $names);
        $this->assertNotContains($parent->name, $names);
        $this->assertNotContains($suspended->name, $names);
        $this->getJson('/api/v1/members?per_page=5000')->assertOk()->assertJsonCount(4, 'data');
    }
}
