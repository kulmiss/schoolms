<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Access\DefaultRoles;
use App\Billing\TellPlatform;
use App\Models\Branch;
use App\Models\ClosureRequest;
use App\Models\FeedbackReport;
use App\Models\Plan;
use App\Models\PlatformAuditEntry;
use App\Models\School;
use App\Models\User;
use App\Models\WhatsNewPost;
use App\Platform\Mail\DataDeletionWarning;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class SuperAdminToolsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private User $teacher;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Africa/Nairobi'));
        // Pro: room for more branches, so a new branch shows when changes are allowed.
        $this->school = $this->makeSchool(['name' => 'Hillside', 'code' => 'HILL', 'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->inSchool($this->school, fn () => Branch::factory()->create(['is_main' => true, 'code' => 'MAIN']));
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER, User::factory()->create(['email' => 'owner@hillside.test']));
        $this->teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->parent = $this->withRole($this->school, DefaultRoles::PARENT);
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['platform_role' => $role, 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
    }

    // ---------------------------------------------------------------- maintenance (D171)

    public function test_maintenance_for_all_schools_makes_them_read_only_with_a_message(): void
    {
        $this->actingAs($this->staff('owner'))->fromApp();
        $this->putJson('/api/v1/platform/maintenance', ['on' => true, 'message' => 'Hi', 'until' => now()->addHours(2)->toIso8601String()])->assertUnprocessable();
        $this->putJson('/api/v1/platform/maintenance', ['on' => true, 'message' => 'Server update tonight'])->assertUnprocessable()->assertJsonValidationErrors('until');
        $this->putJson('/api/v1/platform/maintenance', ['on' => true, 'message' => 'Server update tonight', 'until' => now()->addDays(8)->toIso8601String()])->assertUnprocessable();
        $this->putJson('/api/v1/platform/maintenance', ['on' => true, 'message' => 'Server update tonight', 'until' => now()->addHours(2)->toIso8601String()])
            ->assertOk()->assertJsonPath('all.message', 'Server update tonight');

        $this->switchTo($this->owner)->fromApp();
        $this->getJson('/api/v1/branches')->assertOk();
        $this->postJson('/api/v1/branches', ['name' => 'East', 'code' => 'EAST'])->assertStatus(503)
            ->assertJsonPath('code', 'maintenance')->assertJsonPath('message', 'Server update tonight')
            ->assertJsonPath('until', now()->addHours(2)->utc()->toIso8601ZuluString());
        $this->getJson('/api/v1/auth/me')->assertJsonPath('maintenance.message', 'Server update tonight');

        // Asking SchoolMS for help still works.
        $this->postJson('/api/v1/feedback', ['kind' => 'bug', 'message' => 'Cannot save'])->assertCreated();

        // It ends by itself at the end time.
        $this->travel(2)->hours();
        $this->postJson('/api/v1/branches', ['name' => 'East', 'code' => 'EAST'])->assertCreated();
        $this->getJson('/api/v1/auth/me')->assertJsonPath('maintenance', null);
    }

    public function test_maintenance_for_one_school_and_turning_it_off(): void
    {
        $other = $this->makeSchool(['plan_id' => $this->school->plan_id]);
        $otherOwner = $this->withRole($other, DefaultRoles::OWNER);
        $this->inSchool($other, fn () => Branch::factory()->create(['is_main' => true, 'code' => 'MAIN']));

        $this->actingAs($this->staff('owner'))->fromApp();
        $this->putJson("/api/v1/platform/schools/{$this->school->ulid}/maintenance", ['on' => true, 'message' => 'Moving your data', 'until' => now()->addHour()->toIso8601String()])
            ->assertOk()->assertJsonPath('maintenance.message', 'Moving your data');
        $this->getJson("/api/v1/platform/schools/{$this->school->ulid}")->assertJsonPath('maintenance.message', 'Moving your data');

        $this->switchTo($this->owner)->fromApp()->postJson('/api/v1/branches', ['name' => 'East', 'code' => 'EAST'])->assertStatus(503);
        $this->switchTo($otherOwner)->fromApp()->postJson('/api/v1/branches', ['name' => 'East', 'code' => 'EAST'])->assertCreated();

        $this->switchTo($this->staff('owner'))->fromApp()
            ->putJson("/api/v1/platform/schools/{$this->school->ulid}/maintenance", ['on' => false])->assertOk()->assertJsonPath('maintenance', null);
        $this->switchTo($this->owner)->fromApp()->postJson('/api/v1/branches', ['name' => 'East', 'code' => 'EAST'])->assertCreated();

        $this->assertSame(['maintenance.on', 'maintenance.off'], PlatformAuditEntry::query()->orderBy('seq')->pluck('action')->all());
    }

    public function test_schoolms_staff_who_are_school_members_are_not_stopped(): void
    {
        $helper = $this->staff('support');
        $this->withRole($this->school, DefaultRoles::OWNER, $helper);
        $this->actingAs($this->staff('owner'))->fromApp()
            ->putJson('/api/v1/platform/maintenance', ['on' => true, 'message' => 'Server update', 'until' => now()->addHour()->toIso8601String()])->assertOk();

        $this->switchTo($helper)->fromApp()->postJson('/api/v1/branches', ['name' => 'East', 'code' => 'EAST'])->assertCreated();
        $this->getJson('/api/v1/auth/me')->assertJsonPath('maintenance', null);
    }

    public function test_only_the_owner_turns_maintenance_on(): void
    {
        foreach (['support', 'billing'] as $role) {
            $this->switchTo($this->staff($role))->fromApp()
                ->putJson('/api/v1/platform/maintenance', ['on' => false])->assertForbidden();
        }
    }

    // ---------------------------------------------------------------- what's new

    public function test_whats_new_posts_reach_the_right_people_and_can_be_marked_seen(): void
    {
        $this->actingAs($this->staff('owner'))->fromApp();
        $everyone = $this->postJson('/api/v1/platform/whats-new', ['title' => 'Dark mode', 'body' => 'Try it in settings.', 'audience' => 'everyone', 'publish' => true])->assertCreated()->json('id');
        $this->travel(1)->minutes();
        $this->postJson('/api/v1/platform/whats-new', ['title' => 'Payroll', 'body' => 'Payslips are here.', 'audience' => 'staff', 'publish' => true])->assertCreated();
        $this->travel(1)->minutes();
        $this->postJson('/api/v1/platform/whats-new', ['title' => 'Billing', 'body' => 'Invoices by email.', 'audience' => 'owners', 'publish' => true])->assertCreated();
        $this->postJson('/api/v1/platform/whats-new', ['title' => 'Draft', 'body' => 'Not yet.', 'audience' => 'everyone', 'publish' => false])->assertCreated();
        $this->postJson('/api/v1/platform/whats-new', ['title' => 'Bad', 'body' => 'x', 'audience' => 'all', 'publish' => true])->assertUnprocessable();

        $this->switchTo($this->owner)->fromApp()->getJson('/api/v1/whats-new')->assertOk()
            ->assertJsonPath('unread', 3)->assertJsonPath('data.0.title', 'Billing')->assertJsonCount(3, 'data');
        $this->switchTo($this->teacher)->fromApp()->getJson('/api/v1/whats-new')->assertJsonPath('unread', 2)->assertJsonCount(2, 'data');
        $this->switchTo($this->parent)->fromApp()->getJson('/api/v1/whats-new')->assertJsonPath('unread', 1)->assertJsonPath('data.0.title', 'Dark mode');

        $this->postJson('/api/v1/whats-new/seen')->assertOk();
        $this->getJson('/api/v1/whats-new')->assertJsonPath('unread', 0)->assertJsonPath('data.0.new', false);

        // Editing a published post does not make it new again.
        $this->travel(1)->minutes();
        $this->switchTo($this->staff('owner'))->fromApp()
            ->putJson("/api/v1/platform/whats-new/$everyone", ['title' => 'Dark mode!', 'body' => 'Try it.', 'audience' => 'everyone', 'publish' => true])->assertOk();
        $this->switchTo($this->parent)->fromApp()->getJson('/api/v1/whats-new')->assertJsonPath('unread', 0)->assertJsonPath('data.0.title', 'Dark mode!');

        // Unpublished and deleted posts are gone from the app.
        $this->switchTo($this->staff('owner'))->fromApp()->deleteJson("/api/v1/platform/whats-new/$everyone")->assertOk();
        $this->switchTo($this->parent)->fromApp()->getJson('/api/v1/whats-new')->assertJsonCount(0, 'data');
        $this->assertSame(0, WhatsNewPost::query()->where('ulid', $everyone)->count());
    }

    public function test_only_the_owner_writes_posts(): void
    {
        $this->actingAs($this->staff('support'))->fromApp()->getJson('/api/v1/platform/whats-new')->assertForbidden();
    }

    // ---------------------------------------------------------------- feedback

    public function test_feedback_with_a_screenshot_reaches_super_admin(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $id = $this->post('/api/v1/feedback', [
            'kind' => 'bug',
            'message' => 'The save button does nothing.',
            'page' => 'https://app.test/attendance?student=abc#x',
            'screenshot' => UploadedFile::fake()->image('shot.png', 800, 600),
        ], ['Accept' => 'application/json'])->assertCreated()->json('id');

        $this->postJson('/api/v1/feedback', ['kind' => 'bug', 'message' => 'x'])->assertUnprocessable();
        $this->post('/api/v1/feedback', ['kind' => 'bug', 'message' => 'Not a picture', 'screenshot' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('screenshot');

        $row = $this->inSchool($this->school, fn (): FeedbackReport => FeedbackReport::query()->where('ulid', $id)->firstOrFail());
        $this->assertSame('/attendance', $row->page);
        $this->assertNotNull($row->screenshot_file_id);
        Queue::assertPushed(TellPlatform::class, fn (TellPlatform $j): bool => $j->subject === 'Feedback (bug) from Hillside' && str_contains($j->text, 'The save button does nothing.'));

        foreach (['support', 'owner'] as $role) {
            $this->switchTo($this->staff($role))->fromApp();
            $this->getJson('/api/v1/platform/feedback?status=new')->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.school.name', 'Hillside')->assertJsonPath('data.0.screenshot', true);
            $this->get("/api/v1/platform/feedback/$id/screenshot")->assertOk()->assertHeader('Content-Type', 'image/webp');
        }

        $this->patchJson("/api/v1/platform/feedback/$id", ['status' => 'done'])->assertOk();
        $this->getJson('/api/v1/platform/feedback?status=new')->assertJsonCount(0, 'data');
        $this->switchTo($this->staff('billing'))->fromApp()->getJson('/api/v1/platform/feedback')->assertForbidden();
    }

    // ---------------------------------------------------------------- closure + retention (D170)

    public function test_the_owner_asks_to_close_and_super_admin_approves_with_a_deletion_date(): void
    {
        $this->actingAs($this->teacher)->fromApp()->postJson('/api/v1/closure', ['reason' => 'We are merging with another school.', 'code' => 'HILL'])->assertForbidden();

        $this->switchTo($this->owner)->fromApp();
        $this->postJson('/api/v1/closure', ['reason' => 'We are merging with another school.', 'code' => 'nope'])->assertUnprocessable();
        $id = $this->postJson('/api/v1/closure', ['reason' => 'We are merging with another school.', 'code' => 'hill'])->assertCreated()->json('id');
        $this->postJson('/api/v1/closure', ['reason' => 'Again and again and again.', 'code' => 'HILL'])->assertStatus(409);
        $this->getJson('/api/v1/closure')->assertJsonPath('request.id', $id);
        Queue::assertPushed(TellPlatform::class, fn (TellPlatform $j): bool => $j->subject === 'Closure request: Hillside');

        $this->switchTo($this->staff('billing'))->fromApp()->getJson('/api/v1/platform/closures')->assertForbidden();
        $this->switchTo($this->staff('owner'))->fromApp();
        $this->getJson('/api/v1/platform/closures?status=open')->assertJsonCount(1, 'data')->assertJsonPath('data.0.by.email', 'owner@hillside.test');
        $this->postJson("/api/v1/platform/closures/$id", ['decision' => 'approve', 'keep_days' => 3, 'reason' => 'As asked'])->assertUnprocessable();
        $this->postJson("/api/v1/platform/closures/$id", ['decision' => 'approve', 'reason' => 'As asked'])->assertOk();
        $this->postJson("/api/v1/platform/closures/$id", ['decision' => 'decline', 'reason' => 'Changed'])->assertStatus(409);

        $school = $this->school->refresh();
        $this->assertSame(School::STATUS_CLOSED, $school->status);
        // Default: 90 days after closing.
        $this->assertSame('2027-03-10', $school->delete_data_on?->toDateString());
        $this->assertSame(['new' => '2027-03-10'], PlatformAuditEntry::query()->where('action', 'closure.approved')->sole()->changes['delete_data_on']);

        // The school cannot be used any more.
        $this->switchTo($this->owner)->fromApp()->getJson('/api/v1/branches')->assertForbidden();
    }

    public function test_the_owner_can_withdraw_and_super_admin_can_decline(): void
    {
        $this->actingAs($this->owner)->fromApp();
        $this->postJson('/api/v1/closure', ['reason' => 'We are merging with another school.', 'code' => 'HILL'])->assertCreated();
        $this->deleteJson('/api/v1/closure')->assertOk();
        $this->deleteJson('/api/v1/closure')->assertNotFound();
        $id = $this->postJson('/api/v1/closure', ['reason' => 'We are merging after all, sorry.', 'code' => 'HILL'])->assertCreated()->json('id');

        $this->switchTo($this->staff('owner'))->fromApp()
            ->postJson("/api/v1/platform/closures/$id", ['decision' => 'decline', 'reason' => 'Talked by phone'])->assertOk();
        $this->assertSame(School::STATUS_ACTIVE, $this->school->refresh()->status);
        $this->assertSame([ClosureRequest::WITHDRAWN, ClosureRequest::DECLINED], $this->inSchool($this->school, fn () => ClosureRequest::query()->orderBy('id')->pluck('status')->all()));
    }

    public function test_closing_by_hand_sets_the_deletion_date_and_it_can_be_changed_or_kept(): void
    {
        $this->actingAs($this->staff('owner'))->fromApp();
        $this->patchJson("/api/v1/platform/schools/{$this->school->ulid}", ['status' => 'closed', 'keep_days' => null, 'reason' => 'Unpaid for a year'])->assertOk();
        $this->getJson("/api/v1/platform/schools/{$this->school->ulid}")->assertJsonPath('delete_data_on', null);

        $url = "/api/v1/platform/schools/{$this->school->ulid}/retention";
        $this->putJson($url, ['delete_data_on' => '2026-12-16', 'reason' => 'Asked by owner'])->assertUnprocessable();
        $this->putJson($url, ['delete_data_on' => '2026-12-17', 'reason' => 'Asked by owner'])->assertOk();
        $this->assertSame('2026-12-17', $this->school->refresh()->delete_data_on?->toDateString());
        $this->putJson($url, ['delete_data_on' => null, 'reason' => 'Keep it'])->assertOk();
        $this->assertNull($this->school->refresh()->delete_data_on);

        $open = $this->makeSchool();
        $this->putJson("/api/v1/platform/schools/{$open->ulid}/retention", ['delete_data_on' => '2027-01-30', 'reason' => 'x x x'])->assertStatus(409);
    }

    public function test_the_owner_is_warned_7_days_before_and_the_data_goes_on_the_day(): void
    {
        config(['schoolms.notifications.fake' => false]);
        Mail::fake();
        $this->school->forceFill(['status' => School::STATUS_CLOSED, 'delete_data_on' => '2026-12-20'])->save();

        $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00', 'Africa/Nairobi'));
        $this->artisan('schools:retention')->assertSuccessful();
        Mail::assertNothingSent();

        $this->travelTo(CarbonImmutable::parse('2026-12-13 00:30', 'Africa/Nairobi'));
        $this->artisan('schools:retention')->assertSuccessful();
        $this->artisan('schools:retention')->assertSuccessful();
        Mail::assertSent(DataDeletionWarning::class, fn (DataDeletionWarning $m): bool => $m->hasTo('owner@hillside.test') && $m->date === '20 Dec 2026');
        Mail::assertSentCount(1);
        $this->assertNull($this->school->refresh()->data_deleted_at);

        $this->travelTo(CarbonImmutable::parse('2026-12-19 23:50', 'Africa/Nairobi'));
        $this->artisan('schools:retention')->assertSuccessful();
        $this->assertNull($this->school->refresh()->data_deleted_at);

        $this->travelTo(CarbonImmutable::parse('2026-12-20 00:10', 'Africa/Nairobi'));
        $this->artisan('schools:retention')->assertSuccessful();
        $school = $this->school->refresh();
        $this->assertNotNull($school->data_deleted_at);
        $this->assertNull($school->delete_data_on);
        $this->assertSame(0, $this->context()->bypass(fn (): int => Branch::query()->where('school_id', $school->id)->count()));
        $this->assertNull(User::query()->find($this->teacher->id));
    }

    public function test_kept_and_open_schools_are_never_deleted(): void
    {
        $kept = $this->makeSchool(['status' => School::STATUS_CLOSED, 'delete_data_on' => null]);
        $notClosed = $this->makeSchool(['status' => School::STATUS_SUSPENDED, 'delete_data_on' => '2026-12-01']);

        $this->artisan('schools:retention')->assertSuccessful();

        $this->assertNull($kept->refresh()->data_deleted_at);
        $this->assertNull($notClosed->refresh()->data_deleted_at);
        $this->assertNull($this->school->refresh()->data_deleted_at);
    }
}
