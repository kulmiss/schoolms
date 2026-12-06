<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Access\DefaultRoles;
use App\Billing\BillingCheck;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\PlatformAuditEntry;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Notifications\Models\UserNotification;
use Modules\Students\Models\Student;
use Tests\TestCase;

final class BillingCheckTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // Last paid day: 31 Jan 2027 (Nairobi).
        $this->school = $this->makeSchool([
            'plan_id' => Plan::query()->where('key', 'basic')->value('id'),
            'billing_period' => 'monthly',
            'plan_ends_on' => '2027-01-31',
        ]);
        $this->inSchool($this->school, fn () => Branch::factory()->create(['is_main' => true, 'code' => 'MAIN']));
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
    }

    private function at(string $nairobiTime): void
    {
        $this->travelTo(CarbonImmutable::parse($nairobiTime, 'Africa/Nairobi'));
    }

    private function check(): void
    {
        $this->artisan('billing:check')->assertSuccessful();
    }

    /**
     * @return list<string>
     */
    private function titles(): array
    {
        return $this->inSchool($this->school, fn (): array => UserNotification::query()->where('user_id', $this->owner->id)
            ->where('type', BillingCheck::TYPE)->orderBy('id')->pluck('title')->all());
    }

    public function test_reminders_14_7_and_1_days_before_each_once(): void
    {
        $this->at('2027-01-16 10:00'); // 15 days left
        $this->check();
        $this->assertSame([], $this->titles());

        foreach (['2027-01-17 00:10', '2027-01-17 05:00', '2027-01-20 10:00'] as $time) { // 14, 14, 11 days left
            $this->at($time);
            $this->check();
        }

        $this->assertSame(['Your plan ends on 31 Jan 2027'], $this->titles());
        $this->assertSame(14, $this->school->refresh()->plan_reminded);

        foreach (['2027-01-24 09:00', '2027-01-29 09:00', '2027-01-30 09:00', '2027-01-30 22:00', '2027-01-31 09:00'] as $time) { // 7, 2, 1, 1, 0
            $this->at($time);
            $this->check();
        }

        $this->assertCount(3, $this->titles());
        $this->assertSame(1, $this->school->refresh()->plan_reminded);

        $body = $this->inSchool($this->school, fn () => UserNotification::query()->latest('id')->first());
        $this->assertSame('Your Basic plan ends on 31 Jan 2027. Ask us to renew it to keep all its features.', $body?->body);
        $this->assertSame('/settings/billing', $body?->url);
    }

    public function test_missed_days_send_only_the_latest_reminder(): void
    {
        // The server was down: from 20 days left straight to 5.
        $this->at('2027-01-26 10:00');
        $this->check();

        $this->assertCount(1, $this->titles());
        $this->assertSame(7, $this->school->refresh()->plan_reminded);
    }

    public function test_the_school_time_zone_decides_the_day(): void
    {
        $auckland = $this->makeSchool(['timezone' => 'Pacific/Auckland', 'plan_id' => $this->school->plan_id, 'plan_ends_on' => '2027-01-31']);
        $owner = $this->withRole($auckland, DefaultRoles::OWNER);

        // 15:00 on 16 Jan in Nairobi is 01:00 on 17 Jan in Auckland: 14 days left there, 15 here.
        $this->at('2027-01-16 15:00');
        $this->check();

        $this->assertSame([], $this->titles());
        $this->assertSame(14, $auckland->refresh()->plan_reminded);
        $this->assertSame(1, $this->inSchool($auckland, fn (): int => UserNotification::query()->where('user_id', $owner->id)->count()));
    }

    public function test_grace_then_free_when_the_school_fits(): void
    {
        $this->at('2027-02-01 09:00'); // 1 day after the end
        $this->check();
        $this->assertSame('Your plan has ended', $this->titles()[0]);
        $this->assertSame(0, $this->school->refresh()->plan_reminded);
        $this->assertSame('basic', $this->school->plan?->key);

        $this->at('2027-02-07 23:00'); // 7th grace day: nothing changes
        $this->check();
        $this->assertCount(1, $this->titles());
        $this->assertSame('basic', $this->school->refresh()->plan?->key);

        $this->at('2027-02-08 00:30'); // 8 days after: Free
        $this->check();

        $school = $this->school->refresh();
        $this->assertSame('free', $school->plan?->key);
        $this->assertSame(School::STATUS_ACTIVE, $school->status);
        $this->assertNull($school->plan_ends_on);
        $this->assertNull($school->billing_period);
        $this->assertSame('Your school is now on the Free plan', $this->titles()[1]);
        $this->assertSame('free', PlatformAuditEntry::query()->where('action', 'billing.lapsed')->sole()->changes['plan']['new']);

        // Nothing more happens later.
        $this->at('2027-03-01 10:00');
        $this->check();
        $this->assertCount(2, $this->titles());
    }

    public function test_grace_then_read_only_when_the_school_is_too_big_for_free(): void
    {
        $this->inSchool($this->school, fn () => Student::factory()->count(51)->create());

        $this->at('2027-02-08 10:00');
        $this->check();

        $school = $this->school->refresh();
        $this->assertSame(School::STATUS_READ_ONLY, $school->status);
        $this->assertNotNull($school->billing_lapsed_at);
        $this->assertSame('basic', $school->plan?->key);
        $this->assertSame(['Your school is now read-only'], $this->titles());

        // Data is safe and can be read; changes are blocked; the plan page still works.
        $this->actingAs($this->owner)->fromApp()->getJson('/api/v1/branches')->assertOk();
        $this->postJson('/api/v1/branches', ['name' => 'East', 'code' => 'EAST'])->assertForbidden()->assertJsonPath('code', 'school_read_only');
        $this->postJson('/api/v1/billing/upgrade-requests', ['plan' => 'basic', 'period' => 'monthly'])->assertCreated();

        // Super Admin opens it by hand: the check never closes it again for the same end date.
        $school->forceFill(['status' => School::STATUS_ACTIVE])->save();
        $this->at('2027-02-09 10:00');
        $this->check();
        $this->assertSame(School::STATUS_ACTIVE, $school->refresh()->status);
    }

    public function test_free_limits_count_branches_staff_and_inactive_students_do_not_count(): void
    {
        $this->inSchool($this->school, function (): void {
            Student::factory()->count(50)->create();
            Student::factory()->count(5)->create(['status' => 'left']);
        });

        $this->at('2027-02-08 10:00');
        $this->check();
        $this->assertSame('free', $this->school->refresh()->plan?->key);

        // A second school with 2 branches does not fit in Free (1 branch).
        $big = $this->makeSchool(['plan_id' => Plan::query()->where('key', 'pro')->value('id'), 'plan_ends_on' => '2027-01-31']);
        $this->inSchool($big, fn () => Branch::factory()->count(2)->create());
        // A third with 11 staff does not fit either (Free: 10). Parents are not staff.
        $staffy = $this->makeSchool(['plan_id' => Plan::query()->where('key', 'basic')->value('id'), 'plan_ends_on' => '2027-01-31']);
        $this->withRole($staffy, DefaultRoles::OWNER);

        foreach (range(1, 10) as $i) {
            $this->withRole($staffy, DefaultRoles::TEACHER);
        }

        $parents = $this->makeSchool(['plan_id' => Plan::query()->where('key', 'basic')->value('id'), 'plan_ends_on' => '2027-01-31']);
        $this->withRole($parents, DefaultRoles::OWNER);

        foreach (range(1, 12) as $i) {
            $this->withRole($parents, DefaultRoles::PARENT);
        }

        $this->check();

        $this->assertSame(School::STATUS_READ_ONLY, $big->refresh()->status);
        $this->assertSame(School::STATUS_READ_ONLY, $staffy->refresh()->status);
        $this->assertSame(School::STATUS_ACTIVE, $parents->refresh()->status);
        $this->assertSame('free', $parents->plan?->key);
    }

    public function test_demo_suspended_and_hand_set_schools_are_left_alone(): void
    {
        $demo = $this->makeSchool(['is_demo' => true, 'plan_id' => Plan::query()->where('key', 'pro')->value('id'), 'plan_ends_on' => '2027-01-01']);
        $paused = $this->makeSchool(['status' => School::STATUS_SUSPENDED, 'plan_id' => Plan::query()->where('key', 'pro')->value('id'), 'plan_ends_on' => '2027-01-01']);
        $byHand = $this->makeSchool(['plan_id' => Plan::query()->where('key', 'pro')->value('id')]);

        $this->at('2027-03-01 10:00');
        $this->check();

        $this->assertSame('pro', $demo->refresh()->plan?->key);
        $this->assertSame(School::STATUS_SUSPENDED, $paused->refresh()->status);
        $this->assertSame('pro', $byHand->refresh()->plan?->key);
        $this->assertSame('free', $this->school->refresh()->plan?->key);
    }

    public function test_renewing_starts_the_reminders_again(): void
    {
        $this->at('2027-01-30 10:00');
        $this->check();
        $this->assertSame(1, $this->school->refresh()->plan_reminded);

        $staff = User::factory()->create(['platform_role' => 'billing', 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
        $this->actingAs($staff)->fromApp()->postJson("/api/v1/platform/schools/{$this->school->ulid}/billing/activate", ['plan' => 'basic', 'period' => 'monthly', 'reason' => 'Renewed'])
            ->assertCreated()->assertJsonPath('starts_on', '2027-02-01')->assertJsonPath('ends_on', '2027-02-28');
        $this->assertNull($this->school->refresh()->plan_reminded);

        $this->at('2027-02-14 10:00'); // 14 days left
        $this->check();
        $this->assertCount(2, $this->titles());
    }
}
