<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Access\DefaultRoles;
use App\Models\Membership;
use App\Models\PlatformAuditEntry;
use App\Models\School;
use App\Models\User;
use App\Platform\Impersonation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class ViewAsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        // Times in answers are compared to the second.
        $this->freezeSecond();
        $this->school = $this->makeSchool(['name' => 'Hillside']);
        $this->withRole($this->school, DefaultRoles::OWNER);
        $this->teacher = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Tina Teacher']));
        $this->owner = $this->staff('owner');
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['platform_role' => $role, 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
    }

    private function start(?User $target = null, ?School $school = null): TestResponse
    {
        return $this->postJson('/api/v1/platform/schools/'.($school ?? $this->school)->ulid.'/view-as', [
            'user' => ($target ?? $this->teacher)->ulid,
            'reason' => 'Ticket 42: cannot see the timetable',
        ]);
    }

    /**
     * @return list<string>
     */
    private function actions(): array
    {
        return PlatformAuditEntry::query()->orderBy('seq')->pluck('action')->all();
    }

    public function test_the_owner_views_the_app_as_a_school_user(): void
    {
        $this->actingAs($this->owner)->fromApp();
        $this->start()->assertOk()->assertJsonPath('minutes', 60);

        $this->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('user.id', $this->teacher->ulid)
            ->assertJsonPath('user.is_platform_staff', false)
            ->assertJsonPath('current_school', $this->school->ulid)
            ->assertJsonPath('view_as.name', 'Tina Teacher')
            ->assertJsonPath('view_as.school', 'Hillside')
            ->assertJsonPath('view_as.ends_at', now()->addMinutes(60)->toIso8601ZuluString())
            ->assertJsonPath('access.is_owner', false);

        // The teacher's own rights, not more.
        $this->getJson('/api/v1/roles')->assertForbidden();
        // Super Admin is not there while viewing as someone.
        $this->getJson('/api/v1/platform/overview')->assertNotFound();

        $started = PlatformAuditEntry::query()->where('action', 'impersonation.started')->sole();
        $this->assertSame($this->owner->id, $started->actor_user_id);
        $this->assertSame($this->school->id, $started->target_school_id);
        $this->assertSame($this->teacher->ulid, $started->subject_id);
        $this->assertSame('Ticket 42: cannot see the timetable', $started->changes['reason']['new']);
    }

    public function test_every_change_goes_in_the_private_log_as_the_owner(): void
    {
        $this->actingAs($this->owner)->fromApp();
        $this->start()->assertOk();

        $this->putJson('/api/v1/notifications/preferences', ['type' => 'announcements.new', 'channel' => 'email', 'enabled' => false]);
        $this->getJson('/api/v1/notifications/preferences')->assertOk();

        $action = PlatformAuditEntry::query()->where('action', 'impersonation.action')->sole();
        $this->assertSame($this->owner->id, $action->actor_user_id);
        $this->assertSame('PUT', $action->changes['method']['new']);
        $this->assertSame('/api/v1/notifications/preferences', $action->changes['path']['new']);
        $this->assertSame('api.v1.notifications.preferences.save', $action->changes['route']['new']);
        // The same view: its changes can be read together.
        $this->assertSame(PlatformAuditEntry::query()->where('action', 'impersonation.started')->sole()->changes['session']['new'], $action->changes['session']['new']);
    }

    public function test_the_view_stays_in_the_chosen_school(): void
    {
        $other = $this->makeSchool(['name' => 'Riverside']);
        $this->memberOf($other, $this->teacher);
        $this->actingAs($this->owner)->fromApp();
        $this->start()->assertOk();

        // Even when the app asks for the person's other school.
        $this->withHeader('X-School', $other->ulid)->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('current_school', $this->school->ulid);
    }

    public function test_the_persons_own_sign_in_cannot_be_changed(): void
    {
        $this->actingAs($this->owner)->fromApp();
        $this->start()->assertOk();

        $this->postJson('/api/v1/auth/password', ['current_password' => 'x', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertForbidden()->assertJsonPath('code', 'view_as_blocked');
        $this->deleteJson('/api/v1/auth/two-factor')->assertForbidden()->assertJsonPath('code', 'view_as_blocked');
        $this->postJson('/api/v1/auth/two-factor')->assertForbidden();
        $this->postJson('/api/v1/auth/logout-everywhere')->assertForbidden();
        $this->postJson('/api/v1/notifications/push', ['endpoint' => 'https://push.example/1'])->assertForbidden();
        $this->postJson('/api/v1/auth/school', ['school' => $this->school->ulid])->assertForbidden();

        $this->assertSame(0, PlatformAuditEntry::query()->where('action', 'impersonation.action')->count());
    }

    public function test_end_puts_the_owner_back(): void
    {
        $this->actingAs($this->owner)->fromApp();
        $this->start()->assertOk();

        // The app still sends the viewed school with the request.
        $this->withHeader('X-School', $this->school->ulid)->postJson('/api/v1/auth/view-as/end')->assertOk()->assertJsonPath('school', $this->school->ulid);
        $this->withoutHeader('X-School');
        $this->getJson('/api/v1/auth/me')->assertJsonPath('user.id', $this->owner->ulid)->assertJsonPath('view_as', null);
        $this->getJson('/api/v1/platform/overview')->assertOk();

        $ended = PlatformAuditEntry::query()->where('action', 'impersonation.ended')->sole();
        $this->assertSame('ended', $ended->changes['why']['new']);
        $this->assertSame($this->owner->id, $ended->actor_user_id);

        // Ending twice is harmless.
        $this->postJson('/api/v1/auth/view-as/end')->assertOk()->assertJsonPath('school', null);
    }

    public function test_sign_out_ends_the_view_but_keeps_the_owner_signed_in(): void
    {
        $this->actingAs($this->owner)->fromApp();
        $this->start()->assertOk();

        $this->postJson('/api/v1/auth/logout')->assertOk()->assertJsonPath('view_as_ended', true);
        $this->getJson('/api/v1/platform/overview')->assertOk();
        $this->assertSame(['impersonation.started', 'impersonation.ended'], $this->actions());
    }

    public function test_the_view_ends_after_60_minutes(): void
    {
        $this->actingAs($this->owner)->fromApp();
        $this->start()->assertOk();

        $this->travel(59)->minutes();
        $this->getJson('/api/v1/auth/me')->assertJsonPath('user.id', $this->teacher->ulid);

        $this->travel(1)->minutes();
        $this->getJson('/api/v1/auth/me')->assertStatus(409)->assertJsonPath('code', 'view_as_ended');
        $this->getJson('/api/v1/auth/me')->assertJsonPath('user.id', $this->owner->ulid);

        $ended = PlatformAuditEntry::query()->where('action', 'impersonation.ended')->sole();
        $this->assertSame('timeout', $ended->changes['why']['new']);
        $this->assertSame(60, $ended->changes['minutes']['new']);
    }

    public function test_the_view_ends_when_it_is_no_longer_allowed(): void
    {
        $this->actingAs($this->owner)->fromApp();
        $this->start()->assertOk();

        $this->context()->bypass(fn () => Membership::query()->where('user_id', $this->teacher->id)->update(['status' => Membership::STATUS_SUSPENDED]));

        $this->getJson('/api/v1/auth/me')->assertStatus(409)->assertJsonPath('code', 'view_as_ended');
        $this->assertSame('invalid', PlatformAuditEntry::query()->where('action', 'impersonation.ended')->sole()->changes['why']['new']);
    }

    public function test_only_the_platform_owner_can_view_as_and_never_as_staff(): void
    {
        foreach (['support', 'billing'] as $role) {
            $this->switchTo($this->staff($role))->fromApp();
            $this->start()->assertForbidden();
            $this->getJson("/api/v1/platform/schools/{$this->school->ulid}/members")->assertForbidden();
        }

        $this->switchTo($this->owner)->fromApp();
        $helper = $this->staff('support');
        $this->memberOf($this->school, $helper);
        $this->start($helper)->assertUnprocessable()->assertJsonPath('message', 'You cannot view as SchoolMS staff.');
        $this->start($this->owner)->assertUnprocessable();

        $stranger = User::factory()->create();
        $this->start($stranger)->assertUnprocessable()->assertJsonPath('message', 'This person is not an active member of this school.');

        $paused = $this->makeSchool(['status' => School::STATUS_SUSPENDED]);
        $member = $this->withRole($paused, DefaultRoles::TEACHER);
        $this->start($member, $paused)->assertUnprocessable()->assertJsonPath('message', 'This school is paused or closed. Open it first.');

        $this->postJson("/api/v1/platform/schools/{$this->school->ulid}/view-as", ['user' => $this->teacher->ulid])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->assertSame([], $this->actions());
    }

    public function test_view_as_needs_two_step_sign_in(): void
    {
        $this->owner->forceFill(['two_factor_confirmed_at' => null])->save();
        $this->actingAs($this->owner)->fromApp();

        $this->start()->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
    }

    public function test_the_member_list_has_no_staff_and_can_be_searched(): void
    {
        $helper = $this->staff('support');
        $this->memberOf($this->school, $helper);
        $this->actingAs($this->owner)->fromApp();

        $this->getJson("/api/v1/platform/schools/{$this->school->ulid}/members")->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.owner', true)
            ->assertJsonPath('data.1.name', 'Tina Teacher')
            ->assertJsonPath('data.1.roles.0', 'roles.teacher');
        $this->getJson("/api/v1/platform/schools/{$this->school->ulid}/members?search=tina")->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/platform/schools/{$this->school->ulid}/members?search=%25")->assertJsonCount(0, 'data');
    }

    public function test_a_session_from_someone_else_is_ignored(): void
    {
        $other = $this->staff('owner');
        $this->actingAs($this->owner)->fromApp()->withSession([Impersonation::SESSION_KEY => [
            'id' => 'x', 'owner' => $other->id, 'user' => $this->teacher->id, 'school' => $this->school->id,
            'school_ulid' => $this->school->ulid, 'started' => now()->getTimestamp(), 'expires' => now()->addHour()->getTimestamp(),
        ]]);

        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('user.id', $this->owner->ulid)->assertJsonPath('view_as', null);
    }
}
