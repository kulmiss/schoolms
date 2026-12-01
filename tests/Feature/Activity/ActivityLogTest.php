<?php

declare(strict_types=1);

namespace Tests\Feature\Activity;

use App\Access\DefaultRoles;
use App\Activity\ActivityChain;
use App\Activity\ActivityLog;
use App\Activity\ChainVerifier;
use App\Invitations\InvitationService;
use App\Models\ActivityEntry;
use App\Models\Branch;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Tenancy\AppendOnlyViolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;

final class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->school = $this->makeSchool(['name' => 'Hillside', 'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
    }

    /**
     * @return list<ActivityEntry>
     */
    private function entries(?School $school = null, ?string $action = null): array
    {
        return $this->inSchool($school ?? $this->school, fn () => ActivityEntry::query()
            ->when($action !== null, fn ($q) => $q->where('action', $action))
            ->orderBy('seq')->get()->all());
    }

    private function verify(?School $school = null): array
    {
        return app(ChainVerifier::class)->verify($school ?? $this->school)->toArray();
    }

    public function test_a_new_school_logs_one_school_row_and_not_its_eight_prebuilt_roles(): void
    {
        $this->assertCount(1, $this->entries(action: 'school.created'));
        $this->assertCount(0, $this->entries(action: 'role.created'));
        $this->assertSame(8, $this->inSchool($this->school, fn () => Role::query()->count()));
        $this->assertTrue($this->verify()['ok']);
    }

    public function test_creating_a_branch_logs_who_what_and_where(): void
    {
        $this->actingAs($this->owner)->fromApp()
            ->postJson('/api/v1/branches', ['name' => 'North', 'code' => 'north'])->assertCreated();

        [$entry] = $this->entries(action: 'branch.created');
        $this->assertSame($this->owner->id, $entry->actor_user_id);
        $this->assertSame('branch', $entry->subject_type);
        $this->assertSame('North', $entry->subject_label);
        $this->assertSame('127.0.0.1', $entry->ip);
        $this->assertSame(['new' => 'NORTH'], $entry->changes['code']);
        $this->assertArrayNotHasKey('school_id', $entry->changes);
        $this->assertArrayNotHasKey('ulid', $entry->changes);
        $this->assertTrue($this->verify()['ok']);
    }

    public function test_an_update_logs_only_the_changed_fields_with_old_and_new(): void
    {
        $id = $this->actingAs($this->owner)->fromApp()
            ->postJson('/api/v1/roles', ['name' => 'Librarian', 'permissions' => [], 'field_access' => []])->json('id');

        $this->fromApp()->putJson("/api/v1/roles/$id", ['name' => 'Librarian', 'permissions' => ['members.view'], 'field_access' => []])->assertOk();
        // Saving the same values again changes nothing, so nothing is logged.
        $this->fromApp()->putJson("/api/v1/roles/$id", ['name' => 'Librarian', 'permissions' => ['members.view'], 'field_access' => []])->assertOk();

        $updates = $this->entries(action: 'role.updated');
        $this->assertCount(1, $updates);
        // Stored with keys sorted (stable hashing), so compare without caring about key order.
        $this->assertEquals(['permissions' => ['old' => [], 'new' => ['members.view']]], $updates[0]->changes);
    }

    public function test_secrets_are_never_logged_and_contact_details_only_as_changed(): void
    {
        Notification::fake();

        $this->actingAs($this->owner)->fromApp()->postJson('/api/v1/invitations', [
            'name' => 'Halima Noor', 'email' => 'halima.secret@example.com', 'role' => 'teacher',
        ])->assertCreated();

        [$entry] = $this->entries(action: 'invitation.created');
        $raw = $this->inSchool($this->school, fn () => DB::table('activity_log')->where('id', $entry->id)->value('changes'));

        $this->assertStringNotContainsString('halima.secret', (string) $raw);
        $this->assertSame(['masked' => true], $entry->changes['email']);
        $this->assertArrayNotHasKey('token_hash', $entry->changes);
        $this->assertArrayNotHasKey('code_hash', $entry->changes);
        $this->assertSame('Halima Noor', $entry->subject_label);
    }

    public function test_cancelling_an_invitation_is_logged_as_cancelled(): void
    {
        Notification::fake();

        $id = $this->actingAs($this->owner)->fromApp()->postJson('/api/v1/invitations', [
            'name' => 'Halima Noor', 'email' => 'h@example.com', 'role' => 'teacher',
        ])->json('id');
        $this->fromApp()->deleteJson("/api/v1/invitations/$id")->assertOk();

        $this->assertCount(1, $this->entries(action: 'invitation.cancelled'));
    }

    public function test_a_setting_change_is_logged_with_old_and_new_values(): void
    {
        $this->actingAs($this->owner)->fromApp()
            ->patchJson('/api/v1/school/settings', ['settings' => ['security.staff_idle_minutes' => 30]])->assertOk();
        $this->fromApp()
            ->patchJson('/api/v1/school/settings', ['settings' => ['security.staff_idle_minutes' => 60]])->assertOk();

        $rows = $this->entries(action: 'setting.changed');
        $this->assertCount(2, $rows);
        $this->assertSame('security.staff_idle_minutes', $rows[1]->subject_label);
        $this->assertEquals(['old' => 30, 'new' => 60], $rows[1]->changes['value']);
    }

    public function test_school_basics_changes_go_to_the_school_log(): void
    {
        $this->actingAs($this->owner)->fromApp()->patchJson('/api/v1/school', [
            'name' => 'Hillside Primary', 'date_format' => 'YYYY-MM-DD', 'week_start' => 0, 'weekend_days' => [6, 5],
        ])->assertOk();

        $updates = $this->entries(action: 'school.updated');
        $entry = end($updates);
        $this->assertNotFalse($entry);
        $this->assertEquals(['old' => 'Hillside', 'new' => 'Hillside Primary'], $entry->changes['name']);
        $this->assertArrayNotHasKey('activity_seq', $entry->changes);
    }

    public function test_role_changes_of_a_person_are_logged_by_name(): void
    {
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $membership = $this->inSchool($this->school, fn () => Membership::query()->where('user_id', $teacher->id)->firstOrFail());
        $registrar = $this->inSchool($this->school, fn () => Role::query()->where('key', DefaultRoles::REGISTRAR)->value('ulid'));

        $this->actingAs($this->owner)->fromApp()
            ->putJson("/api/v1/members/{$membership->ulid}/roles", ['roles' => [['role' => $registrar, 'branch' => null]]])
            ->assertOk();

        $entries = $this->entries(action: 'membership.roles_changed');
        $last = end($entries);
        $this->assertNotFalse($last);
        $this->assertEquals(['old' => ['roles.teacher'], 'new' => ['roles.registrar']], $last->changes['roles']);
        $this->assertSame($teacher->name, $last->subject_label);

        // The API shows prebuilt role names in words.
        $row = collect($this->fromApp()->getJson('/api/v1/activity?type=membership')->assertOk()->json('data'))
            ->firstWhere('action', 'membership.roles_changed');
        $this->assertSame(['Teacher'], $row['changes']['roles']['old']);
    }

    public function test_using_a_school_is_not_logged(): void
    {
        $before = count($this->entries());

        $this->inSchool($this->school, fn () => Membership::query()->where('user_id', $this->owner->id)->firstOrFail()
            ->forceFill(['last_used_at' => now()])->save());

        $this->assertCount($before, $this->entries());
    }

    public function test_each_school_has_its_own_chain(): void
    {
        $other = $this->makeSchool();
        $this->inSchool($this->school, fn () => app(ActivityLog::class)->record('test.one'));
        $this->inSchool($other, fn () => app(ActivityLog::class)->record('test.two'));
        $this->inSchool($this->school, fn () => app(ActivityLog::class)->record('test.three'));

        $mine = $this->entries();
        $this->assertSame(range(1, count($mine)), array_map(fn ($e) => $e->seq, $mine));
        $this->assertSame(ActivityChain::GENESIS, $mine[0]->prev_hash);

        for ($i = 1; $i < count($mine); $i++) {
            $this->assertSame($mine[$i - 1]->hash, $mine[$i]->prev_hash);
        }

        $this->assertTrue($this->verify()['ok']);
        $this->assertTrue($this->verify($other)['ok']);
        $this->assertSame(['test.two'], array_values(array_filter(array_map(fn ($e) => $e->action, $this->entries($other)), fn ($a) => str_starts_with($a, 'test.'))));
    }

    public function test_a_rolled_back_change_leaves_no_log_row_and_the_chain_intact(): void
    {
        $before = count($this->entries());

        try {
            $this->inSchool($this->school, fn () => DB::transaction(function (): void {
                Branch::factory()->create(['name' => 'Ghost']);
                throw new RuntimeException('stop');
            }));
        } catch (RuntimeException) {
        }

        $this->assertCount($before, $this->entries());
        $this->assertTrue($this->verify()['ok']);
        $this->inSchool($this->school, fn () => app(ActivityLog::class)->record('test.after'));
        $this->assertTrue($this->verify()['ok']);
    }

    public function test_changing_a_row_in_the_database_is_detected(): void
    {
        $this->inSchool($this->school, function (): void {
            foreach (['a', 'b', 'c'] as $name) {
                app(ActivityLog::class)->record("test.$name");
            }
        });
        $target = $this->entries(action: 'test.b')[0];

        DB::table('activity_log')->where('id', $target->id)->update(['changes' => '{"evil":true}']);

        $this->assertSame(['ok' => false, 'checked' => $target->seq - 1, 'broken_at' => $target->seq, 'problem' => 'hash'], $this->verify());
    }

    public function test_changing_a_row_and_its_hash_is_detected_by_the_next_row(): void
    {
        $this->inSchool($this->school, function (): void {
            foreach (['a', 'b', 'c'] as $name) {
                app(ActivityLog::class)->record("test.$name");
            }
        });
        $target = $this->entries(action: 'test.b')[0];

        DB::table('activity_log')->where('id', $target->id)->update(['action' => 'test.innocent']);
        $fresh = $this->inSchool($this->school, fn () => ActivityEntry::query()->findOrFail($target->id));
        DB::table('activity_log')->where('id', $target->id)->update(['hash' => ActivityChain::hash($fresh->hashFields())]);

        $this->assertSame('link', $this->verify()['problem']);
        $this->assertSame($target->seq + 1, $this->verify()['broken_at']);
    }

    public function test_removing_a_middle_row_is_detected(): void
    {
        $this->inSchool($this->school, function (): void {
            foreach (['a', 'b', 'c'] as $name) {
                app(ActivityLog::class)->record("test.$name");
            }
        });
        $target = $this->entries(action: 'test.b')[0];

        DB::table('activity_log')->where('id', $target->id)->delete();

        $this->assertSame(['ok' => false, 'checked' => $target->seq - 1, 'broken_at' => $target->seq, 'problem' => 'gap'], $this->verify());
    }

    public function test_removing_the_newest_rows_is_detected(): void
    {
        $this->inSchool($this->school, fn () => app(ActivityLog::class)->record('test.last'));
        $last = $this->entries(action: 'test.last')[0];

        DB::table('activity_log')->where('id', $last->id)->delete();

        $this->assertSame('head', $this->verify()['problem']);
        $this->assertSame($last->seq, $this->verify()['broken_at']);
    }

    public function test_log_rows_cannot_be_changed_or_removed_through_the_app(): void
    {
        $entry = $this->entries()[0];

        $this->inSchool($this->school, function () use ($entry): void {
            foreach ([
                fn () => $entry->forceFill(['action' => 'x'])->save(),
                fn () => $entry->delete(),
                fn () => ActivityEntry::query()->update(['action' => 'x']),
                fn () => ActivityEntry::query()->delete(),
                fn () => ActivityEntry::query()->forceDelete(),
                fn () => ActivityEntry::query()->truncate(),
                fn () => ActivityEntry::query()->increment('seq'),
                fn () => ActivityEntry::query()->insert(['action' => 'x']),
            ] as $i => $attempt) {
                try {
                    $attempt();
                    $this->fail("Attempt $i changed the log.");
                } catch (AppendOnlyViolation) {
                    $this->addToAssertionCount(1);
                }
            }
        });

        $this->assertTrue($this->verify()['ok']);
    }

    public function test_the_api_lists_newest_first_in_pages_and_only_this_school(): void
    {
        $other = $this->makeSchool();
        $this->inSchool($other, fn () => app(ActivityLog::class)->record('test.other_school'));
        $this->inSchool($this->school, function (): void {
            for ($i = 1; $i <= 55; $i++) {
                app(ActivityLog::class)->record('test.many');
            }
        });

        $first = $this->actingAs($this->owner)->fromApp()->getJson('/api/v1/activity')->assertOk();
        $ids = array_column($first->json('data'), 'id');
        $this->assertCount(50, $ids);
        $newestFirst = $ids;
        rsort($newestFirst);
        $this->assertSame($newestFirst, $ids);
        $this->assertNotNull($first->json('next_before'));

        $second = $this->fromApp()->getJson('/api/v1/activity?before='.$first->json('next_before'))->assertOk();
        $all = array_merge(array_column($first->json('data'), 'action'), array_column($second->json('data'), 'action'));
        $this->assertNotContains('test.other_school', $all);
        $this->assertNull($second->json('next_before'));
        $this->assertSame(count($this->entries()), count($all));
    }

    public function test_only_people_with_the_right_see_the_log_and_only_the_owner_sees_addresses(): void
    {
        $this->actingAs($this->owner)->fromApp()->postJson('/api/v1/branches', ['name' => 'North', 'code' => 'N'])->assertCreated();

        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->switchTo($teacher)->fromApp()->getJson('/api/v1/activity')->assertForbidden();
        $this->fromApp()->postJson('/api/v1/activity/verify')->assertForbidden();

        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $row = collect($this->switchTo($principal)->fromApp()->getJson('/api/v1/activity?type=branch')->assertOk()->json('data'))->first();
        $this->assertSame('branch.created', $row['action']);
        $this->assertSame($this->owner->name, $row['actor']['name']);
        $this->assertNull($row['ip']);

        $row = collect($this->switchTo($this->owner)->fromApp()->getJson('/api/v1/activity?type=branch')->json('data'))->first();
        $this->assertSame('127.0.0.1', $row['ip']);

        $this->fromApp()->getJson('/api/v1/activity?type=Bad-Type')->assertStatus(422);
    }

    public function test_the_check_button_and_the_command_report_a_broken_chain(): void
    {
        $this->actingAs($this->owner)->fromApp()->postJson('/api/v1/activity/verify')->assertOk()->assertJsonPath('ok', true);
        $this->artisan('activity:verify', ['school' => $this->school->code])->assertSuccessful();

        $first = $this->entries()[0];
        DB::table('activity_log')->where('id', $first->id)->update(['subject_label' => 'changed']);

        $this->fromApp()->postJson('/api/v1/activity/verify')->assertOk()
            ->assertJsonPath('ok', false)->assertJsonPath('problem', 'hash')->assertJsonPath('broken_at', 1);
        $this->artisan('activity:verify')->assertFailed();
    }

    public function test_a_new_school_is_logged_as_done_by_its_owner(): void
    {
        $this->fromApp()->postJson('/api/v1/signup', [
            'school_name' => 'Bright Future Academy', 'country' => 'ET', 'currency' => 'ETB',
            'timezone' => 'Africa/Addis_Ababa', 'calendar' => 'ethiopian', 'name' => 'Abebe Kebede',
            'email' => 'abebe@example.com', 'password' => 'good-password', 'password_confirmation' => 'good-password',
        ])->assertCreated();

        $owner = User::query()->where('email', 'abebe@example.com')->firstOrFail();
        $school = School::query()->where('owner_id', $owner->id)->firstOrFail();
        $rows = $this->entries($school);

        $this->assertSame(
            ['school.created', 'branch.created', 'membership.created', 'membership.roles_changed'],
            array_map(fn ($e) => $e->action, $rows),
        );
        $this->assertSame([$owner->id], array_values(array_unique(array_map(fn ($e) => $e->actor_user_id, $rows))));
        $this->assertTrue($this->verify($school)['ok']);
    }

    public function test_joining_by_invitation_is_logged_as_done_by_the_new_person(): void
    {
        ['token' => $token] = $this->inSchool($this->school, fn () => app(InvitationService::class)->create(
            ['name' => 'Halima Noor', 'email' => 'halima@example.com', 'role_key' => 'teacher'],
            $this->owner,
        ));

        $this->fromApp()->postJson('/api/v1/invitations/accept', [
            'invitation' => $token, 'name' => 'Halima Noor', 'username' => 'halima',
            'password' => 'good-password', 'password_confirmation' => 'good-password',
        ])->assertOk();

        $halima = User::query()->where('username', 'halima')->firstOrFail();
        foreach (['membership.created', 'invitation.accepted', 'membership.roles_changed'] as $action) {
            $rows = $this->entries(action: $action);
            $last = end($rows);
            $this->assertNotFalse($last, $action);
            $this->assertSame($halima->id, $last->actor_user_id, $action);
        }
        // The invitation was made in code here (nobody signed in), so it has no actor.
        $this->assertNull($this->entries(action: 'invitation.created')[0]->actor_user_id);
    }

    public function test_console_jobs_log_without_an_actor_or_address(): void
    {
        $entry = $this->inSchool($this->school, fn () => app(ActivityLog::class)->record('test.console'));

        $this->assertNotNull($entry);
        $this->assertNull($entry->actor_user_id);
        $this->assertNull($entry->ip);
    }

    public function test_hash_input_is_stable_for_key_order_and_unicode(): void
    {
        $this->assertSame(
            ActivityChain::canonicalJson(['b' => 1, 'a' => ['y' => 'Ḥ', 'x' => [3, 1]]]),
            ActivityChain::canonicalJson(['a' => ['x' => [3, 1], 'y' => 'Ḥ'], 'b' => 1]),
        );
        $this->assertSame('{"a":{"x":[3,1],"y":"Ḥ/"},"b":1.0}', ActivityChain::canonicalJson(['b' => 1.0, 'a' => ['y' => 'Ḥ/', 'x' => [3, 1]]]));
    }
}
