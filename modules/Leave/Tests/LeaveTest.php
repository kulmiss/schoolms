<?php

declare(strict_types=1);

namespace Modules\Leave\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Academic\Models\AcademicYear;
use Modules\Calendar\Models\Holiday;
use Modules\Leave\LeaveBook;
use Modules\Leave\Models\LeaveRequest;
use Modules\Notifications\Models\UserNotification;
use Tests\TestCase;

/** Staff leave: types, balances, requests, decisions, unpaid days for payroll (Phase 7 step 1, D157–D158, D161). */
final class LeaveTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $principal;

    private User $vice;

    private User $teacher;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();
        // Tuesday 20 October 2026. Weekends: Saturday and Sunday.
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'weekend_days' => [0, 6], 'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->withRole($this->school, DefaultRoles::OWNER);
        $this->principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL, User::factory()->create(['name' => 'Grace Principal']));
        $this->vice = $this->withRole($this->school, DefaultRoles::VICE_PRINCIPAL, User::factory()->create(['name' => 'Victor Vice']));
        $this->teacher = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Tom Teacher']));
        $this->parent = $this->withRole($this->school, DefaultRoles::PARENT);

        $this->inSchool($this->school, function (): void {
            AcademicYear::factory()->create(['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31', 'is_current' => true]);
            AcademicYear::factory()->create(['name' => '2027/2028', 'starts_on' => '2027-09-01', 'ends_on' => '2028-07-31', 'is_current' => false]);
            // Friday 23 October is a holiday.
            Holiday::factory()->create(['name' => 'Mashujaa Day', 'starts_on' => '2026-10-23', 'ends_on' => '2026-10-23']);
        });
    }

    private function type(string $name): string
    {
        return (string) collect($this->getJson('/api/v1/leave/mine')->assertOk()->json('types'))->firstWhere('name', $name)['id'];
    }

    private function ask(string $type, string $from, string $to): TestResponse
    {
        return $this->postJson('/api/v1/leave', ['type' => $this->type($type), 'starts_on' => $from, 'ends_on' => $to, 'reason' => 'Family matter']);
    }

    /**
     * @return array<string, array{allowed: int|null, taken: int, waiting: int, left: int|null}>
     */
    private function balances(): array
    {
        return collect($this->getJson('/api/v1/leave/mine')->json('balances'))
            ->mapWithKeys(fn (array $b): array => [$b['type'] => ['allowed' => $b['allowed'], 'taken' => $b['taken'], 'waiting' => $b['waiting'], 'left' => $b['left']]])
            ->all();
    }

    public function test_a_request_counts_working_days_and_the_balance(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $this->assertSame(['Annual leave', 'Sick leave', 'Maternity leave', 'Paternity leave', 'Unpaid leave'],
            array_column($this->getJson('/api/v1/leave/mine')->json('types'), 'name'));

        // Monday 19 to Monday 26 October: 8 days, less 1 weekend (2 days) and the holiday = 5 working days.
        $this->ask('Annual leave', '2026-10-19', '2026-10-26')->assertCreated()->assertJsonPath('days', 5);
        $this->assertSame(['allowed' => 21, 'taken' => 0, 'waiting' => 5, 'left' => 16], $this->balances()['Annual leave']);
        $this->assertSame(['allowed' => null, 'taken' => 0, 'waiting' => 0, 'left' => null], $this->balances()['Unpaid leave']);

        // Overlap, too many days, wrong order, no working day, into next year.
        $this->ask('Sick leave', '2026-10-26', '2026-10-27')->assertUnprocessable()->assertJsonPath('errors.starts_on.0', 'You already asked for leave on some of these days.');
        $this->ask('Annual leave', '2026-11-02', '2026-12-04')->assertUnprocessable()
            ->assertJsonPath('errors.ends_on.0', 'Only 16 days of Annual leave are left this school year; this asks for 25.');
        $this->ask('Annual leave', '2026-11-03', '2026-11-02')->assertUnprocessable();
        $this->ask('Annual leave', '2026-10-24', '2026-10-25')->assertUnprocessable()->assertJsonPath('errors.starts_on.0', 'There are no working days in these dates.');
        $this->ask('Annual leave', '2027-07-30', '2027-08-02')->assertUnprocessable()
            ->assertJsonPath('errors.ends_on.0', 'Leave cannot run into the next school year. Ask for two parts.');
        // August (between two years) counts in the next school year.
        $this->ask('Annual leave', '2027-08-02', '2027-08-03')->assertCreated();
        $this->assertSame(16, $this->balances()['Annual leave']['left'], 'Next year has its own days.');

        // Exactly the days left is fine.
        $this->ask('Annual leave', '2026-11-02', '2026-11-23')->assertCreated()->assertJsonPath('days', 16);
        $this->assertSame(0, $this->balances()['Annual leave']['left']);

        // Parents cannot ask for leave.
        $this->switchTo($this->parent)->fromApp();
        $this->getJson('/api/v1/leave/mine')->assertForbidden();
    }

    public function test_approvers_decide_and_the_person_is_told(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $id = $this->ask('Sick leave', '2026-10-21', '2026-10-22')->json('id');
        $this->getJson('/api/v1/leave/requests')->assertForbidden();
        $this->postJson("/api/v1/leave/$id/decide", ['approve' => true])->assertForbidden();
        $told = fn (User $u): array => $this->inSchool($this->school, fn (): array => UserNotification::query()->where('user_id', $u->id)->pluck('title')->all());
        $this->assertSame(['Leave request: Tom Teacher'], $told($this->principal));
        $this->assertSame(['Leave request: Tom Teacher'], $told($this->vice));

        $this->switchTo($this->principal)->fromApp();
        $row = $this->getJson('/api/v1/leave/requests')->assertOk()->json('data.0');
        $this->assertSame(['Tom Teacher', 'Sick leave', 2, 'pending', 8], [$row['name'], $row['type'], $row['days'], $row['status'], $row['left']]);
        $this->postJson("/api/v1/leave/$id/decide", ['approve' => true, 'note' => 'Get well'])->assertOk();
        $this->postJson("/api/v1/leave/$id/decide", ['approve' => false])->assertUnprocessable()->assertJsonPath('errors.request.0', 'This request was already decided.');
        $this->assertSame(['Your leave is approved'], $told($this->teacher));

        $this->switchTo($this->teacher)->fromApp();
        $mine = $this->getJson('/api/v1/leave/mine')->json('requests.0');
        $this->assertSame(['approved', 'Grace Principal', 'Get well'], [$mine['status'], $mine['decided_by'], $mine['decision_note']]);
        $this->assertSame(['allowed' => 10, 'taken' => 2, 'waiting' => 0, 'left' => 8], $this->balances()['Sick leave']);
        // The person cannot cancel approved leave; an approver can.
        $this->postJson("/api/v1/leave/$id/cancel")->assertUnprocessable();
        $this->switchTo($this->vice)->fromApp();
        $this->postJson("/api/v1/leave/$id/cancel")->assertOk();
    }

    public function test_nobody_decides_their_own_leave(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $id = $this->ask('Annual leave', '2026-10-21', '2026-10-21')->json('id');
        $this->postJson("/api/v1/leave/$id/decide", ['approve' => true])->assertUnprocessable()
            ->assertJsonPath('errors.request.0', 'Someone else must decide your own leave.');
        // Pending: the person may cancel it.
        $this->postJson("/api/v1/leave/$id/cancel")->assertOk();
        $this->assertSame(LeaveRequest::CANCELLED, $this->inSchool($this->school, fn () => LeaveRequest::query()->value('status')));

        // Refused leave does not use days.
        $again = $this->ask('Annual leave', '2026-10-21', '2026-10-21')->json('id');
        $this->switchTo($this->vice)->fromApp();
        $this->postJson("/api/v1/leave/$again/decide", ['approve' => false, 'note' => 'Exams week'])->assertOk();
        $this->switchTo($this->principal)->fromApp();
        $this->assertSame(21, $this->balances()['Annual leave']['left']);

        // Approved leave: an approver cannot cancel their own either; another approver can.
        $approved = $this->ask('Annual leave', '2026-10-22', '2026-10-22')->json('id');
        $this->switchTo($this->vice)->fromApp();
        $this->postJson("/api/v1/leave/$approved/decide", ['approve' => true])->assertOk();
        $this->switchTo($this->principal)->fromApp();
        $this->postJson("/api/v1/leave/$approved/cancel")->assertUnprocessable();
        $this->switchTo($this->vice)->fromApp();
        $this->postJson("/api/v1/leave/$approved/cancel")->assertOk();
    }

    public function test_unpaid_days_for_payroll(): void
    {
        $this->actingAs($this->teacher)->fromApp();
        $unpaid = $this->ask('Unpaid leave', '2026-10-21', '2026-10-27')->json('id');
        $paid = $this->ask('Annual leave', '2026-10-28', '2026-10-30')->json('id');
        $this->switchTo($this->principal)->fromApp();
        $this->postJson("/api/v1/leave/$unpaid/decide", ['approve' => true])->assertOk();
        $this->postJson("/api/v1/leave/$paid/decide", ['approve' => true])->assertOk();

        $membership = $this->inSchool($this->school, fn (): int => (int) Membership::query()->where('user_id', $this->teacher->id)->value('id'));
        $days = fn (string $from, string $to): int => $this->inSchool($this->school, fn (): int => app(LeaveBook::class)->unpaidDays($membership, $from, $to));
        // 21–27 October: Wed, Thu, (Fri holiday), (weekend), Mon, Tue = 4 unpaid working days. Paid leave never counts.
        $this->assertSame(4, $days('2026-10-01', '2026-10-31'));
        // Only the part inside the month asked.
        $this->assertSame(2, $days('2026-10-26', '2026-10-31'));
        $this->assertSame(0, $days('2026-11-01', '2026-11-30'));
    }

    public function test_the_types_are_the_schools(): void
    {
        $this->actingAs($this->principal)->fromApp();
        $this->postJson('/api/v1/leave/types', ['name' => 'Study leave', 'days_per_year' => 5, 'paid' => false])->assertCreated();
        $this->postJson('/api/v1/leave/types', ['name' => 'sick leave', 'paid' => true])->assertUnprocessable()->assertJsonPath('errors.name.0', 'This name is already used.');
        $sick = collect($this->getJson('/api/v1/leave/types')->json('data'))->firstWhere('name', 'Sick leave')['id'];
        $this->putJson("/api/v1/leave/types/$sick", ['name' => 'Sick leave', 'days_per_year' => 12, 'paid' => true, 'active' => false])->assertOk()
            ->assertJsonPath('days_per_year', 12);
        $this->assertNotContains('Sick leave', array_column($this->getJson('/api/v1/leave/mine')->json('types'), 'name'));
        $this->assertContains('Study leave', array_column($this->getJson('/api/v1/leave/mine')->json('types'), 'name'));
        $this->assertSame(['allowed' => 5, 'taken' => 0, 'waiting' => 0, 'left' => 5], $this->balances()['Study leave']);

        $this->switchTo($this->teacher)->fromApp();
        $this->postJson('/api/v1/leave/types', ['name' => 'Extra', 'paid' => true])->assertForbidden();
        $this->postJson('/api/v1/leave', ['type' => $sick, 'starts_on' => '2026-10-21', 'ends_on' => '2026-10-21'])->assertUnprocessable()
            ->assertJsonPath('errors.type.0', 'Choose a kind of leave.');
    }

    public function test_the_module_switched_off(): void
    {
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'leave', false);
        $this->actingAs($this->teacher)->fromApp();
        $this->getJson('/api/v1/leave/mine')->assertForbidden();
    }
}
