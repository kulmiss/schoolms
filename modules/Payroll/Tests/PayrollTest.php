<?php

declare(strict_types=1);

namespace Modules\Payroll\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Academic\Models\AcademicYear;
use Modules\Calendar\Models\Holiday;
use Modules\Notifications\Models\UserNotification;
use Modules\Payroll\PayrollDesk;
use Tests\TestCase;

/** Monthly payroll: owner only, setup, absence cut, approval and lock, own payslips (Phase 7 steps 2–3, D153–D156, D161). */
final class PayrollTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private User $principal;

    private User $teacher;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        // Tuesday 20 October 2026 (a holiday). October 2026: 22 weekdays, less the holiday = 21 working days.
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'currency' => 'KES', 'calendar' => 'gregorian', 'weekend_days' => [0, 6],
            'plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $this->teacher = $this->withRole($this->school, DefaultRoles::TEACHER, User::factory()->create(['name' => 'Tom Teacher']));
        $this->accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT, User::factory()->create(['name' => 'Ann Accountant']));

        $this->inSchool($this->school, function (): void {
            AcademicYear::factory()->create(['starts_on' => '2026-09-01', 'ends_on' => '2027-07-31', 'is_current' => true]);
            Holiday::factory()->create(['name' => 'Mashujaa Day', 'starts_on' => '2026-10-20', 'ends_on' => '2026-10-20']);
        });
    }

    private function member(User $user): string
    {
        return (string) $this->inSchool($this->school, fn () => Membership::query()->where('user_id', $user->id)->value('ulid'));
    }

    /** Housing 5,000 (teacher only), transport 10% of basic, tax 10% of gross, pension 5% of basic up to 2,000. */
    private function setUpPay(): void
    {
        $item = fn (array $data): string => $this->postJson('/api/v1/payroll/items', $data + ['cap' => null])->assertCreated()->json('id');
        $housing = $item(['name' => 'Housing', 'kind' => 'allowance', 'method' => 'fixed', 'value' => '5000', 'for_everyone' => false]);
        $item(['name' => 'Transport', 'kind' => 'allowance', 'method' => 'basic', 'value' => '10', 'for_everyone' => true]);
        $item(['name' => 'Income tax', 'kind' => 'deduction', 'method' => 'gross', 'value' => '10', 'for_everyone' => true]);
        $item(['name' => 'Pension', 'kind' => 'deduction', 'method' => 'basic', 'value' => '5', 'cap' => '2000', 'for_everyone' => true]);

        $this->putJson('/api/v1/payroll/staff/'.$this->member($this->teacher), ['basic' => '50000.00', 'on_payroll' => true,
            'items' => [['item' => $housing, 'excluded' => false, 'value' => null]]])->assertOk();
        $this->putJson('/api/v1/payroll/staff/'.$this->member($this->accountant), ['basic' => '40000', 'on_payroll' => true, 'items' => []])->assertOk();
    }

    /**
     * @return array<string, array<string, mixed>> name => slip
     */
    private function slips(string $run): array
    {
        return collect($this->getJson("/api/v1/payroll/runs/$run")->assertOk()->json('slips'))->keyBy('name')->all();
    }

    public function test_only_the_owner_runs_payroll(): void
    {
        foreach ([$this->principal, $this->teacher, $this->accountant] as $user) {
            $this->actingAs($user)->fromApp();
            $this->getJson('/api/v1/payroll/runs')->assertForbidden();
            $this->getJson('/api/v1/payroll/items')->assertForbidden();
        }

        // Even a role given the right by hand is not enough (D153).
        $this->inSchool($this->school, function (): void {
            $role = Role::query()->where('key', DefaultRoles::PRINCIPAL)->sole();
            $role->update(['permissions' => [...$role->permissions, 'payroll.manage']]);
        });
        $this->actingAs($this->principal)->fromApp();
        $this->getJson('/api/v1/payroll/runs')->assertForbidden();
        $this->postJson('/api/v1/payroll/runs', ['year' => 2026, 'month' => 10])->assertForbidden();
        // The payroll totals report too: the owner only.
        $this->getJson('/api/v1/reports/payroll.totals?from=2026-01-01&to=2026-10-31')->assertNotFound();
        $this->assertNotContains('payroll.totals', array_column($this->getJson('/api/v1/reports')->json('data'), 'key'));
    }

    public function test_setup_checks_the_amounts(): void
    {
        $this->actingAs($this->owner)->fromApp();
        $add = fn (array $data) => $this->postJson('/api/v1/payroll/items', $data + ['name' => 'Bonus', 'kind' => 'allowance', 'method' => 'fixed',
            'value' => '100', 'cap' => null, 'for_everyone' => true]);
        $add(['method' => 'gross', 'value' => '5'])->assertUnprocessable()->assertJsonPath('errors.method.0', 'An allowance can be a fixed amount or a share of the basic pay.');
        $add(['kind' => 'deduction', 'method' => 'gross', 'value' => '100.5'])->assertUnprocessable()->assertJsonPath('errors.value.0', 'Write a percent from 0 to 100, like 7.5.');
        $add(['value' => 'ten'])->assertUnprocessable()->assertJsonPath('errors.value.0', 'Write an amount, like 5000.00.');
        $add(['kind' => 'deduction', 'method' => 'basic', 'value' => '7.5', 'cap' => '2000'])->assertCreated()->assertJsonPath('value', '7.5')->assertJsonPath('cap', '2000.00');
        $add(['name' => 'bonus'])->assertUnprocessable()->assertJsonPath('errors.name.0', 'This name is already used.');
        $this->putJson('/api/v1/payroll/staff/'.$this->member($this->teacher), ['basic' => 'a lot', 'on_payroll' => true, 'items' => []])
            ->assertUnprocessable()->assertJsonPath('errors.basic.0', 'Write the basic pay as an amount, like 25000.00.');

        // Parents and students are not staff.
        $parent = $this->withRole($this->school, DefaultRoles::PARENT);
        $this->putJson('/api/v1/payroll/staff/'.$this->member($parent), ['basic' => '1000', 'on_payroll' => true, 'items' => []])->assertNotFound();
        $this->assertSame(['Ann Accountant', 'Tom Teacher'], array_values(array_intersect(['Ann Accountant', 'Tom Teacher'],
            array_column($this->getJson('/api/v1/payroll/staff')->assertOk()->json('data'), 'name'))));
    }

    public function test_a_month_with_unpaid_leave_and_days_the_owner_adds(): void
    {
        // The teacher's unpaid leave, 21–22 October (2 working days), approved by the principal.
        $this->actingAs($this->teacher)->fromApp();
        $unpaid = collect($this->getJson('/api/v1/leave/mine')->json('types'))->firstWhere('name', 'Unpaid leave')['id'];
        $leave = $this->postJson('/api/v1/leave', ['type' => $unpaid, 'starts_on' => '2026-10-21', 'ends_on' => '2026-10-22'])->assertCreated()->json('id');
        $this->switchTo($this->principal)->fromApp();
        $this->postJson("/api/v1/leave/$leave/decide", ['approve' => true])->assertOk();

        $this->switchTo($this->owner)->fromApp();
        $this->setUpPay();
        $this->postJson('/api/v1/payroll/runs', ['year' => 2026, 'month' => 11])->assertUnprocessable()
            ->assertJsonPath('errors.month.0', 'Payroll can be made for this month or earlier months only.');
        $run = $this->postJson('/api/v1/payroll/runs', ['year' => 2026, 'month' => 10])->assertCreated()->json('id');
        $this->postJson('/api/v1/payroll/runs', ['year' => 2026, 'month' => 10])->assertUnprocessable()->assertJsonPath('errors.month.0', 'This month already has a payroll.');
        $this->getJson("/api/v1/payroll/runs/$run")->assertJsonPath('working_days', 21)->assertJsonPath('name', 'October 2026');

        $tom = $this->slips($run)['Tom Teacher'];
        $this->assertSame([2, 0, '4761.90'], [$tom['leave_days'], $tom['extra_days'], $tom['absence_cut']]);
        // The owner adds one more unpaid day: 3 of 21 days.
        $this->putJson('/api/v1/payroll/payslips/'.$tom['id'], ['extra_days' => 22])->assertUnprocessable();
        $this->putJson('/api/v1/payroll/payslips/'.$tom['id'], ['extra_days' => 1])->assertOk();
        $tom = $this->slips($run)['Tom Teacher'];
        // 50,000 × 3 ÷ 21 = 7,142.857… → 7,142.86; gross 42,857.14 + 5,000 + 5,000 = 52,857.14;
        // tax 10% = 5,285.71; pension 5% of 50,000 = 2,500 → capped at 2,000; net 45,571.43.
        $this->assertSame(['7142.86', '52857.14', '7285.71', '45571.43'], [$tom['absence_cut'], $tom['gross'], $tom['deductions'], $tom['net']]);
        $this->assertSame([['Housing', '5000.00'], ['Transport', '5000.00'], ['Income tax', '5285.71'], ['Pension', '2000.00']],
            array_map(fn (array $l): array => [$l['name'], $l['amount']], $tom['lines']));
        $ann = $this->slips($run)['Ann Accountant'];
        $this->assertSame(['44000.00', '6400.00', '37600.00'], [$ann['gross'], $ann['deductions'], $ann['net']]);
        $this->getJson("/api/v1/payroll/runs/$run")->assertJsonPath('net', '83171.43')->assertJsonPath('people', 2);

        // Working it out again keeps the owner's days.
        $this->postJson("/api/v1/payroll/runs/$run/refresh")->assertOk();
        $this->assertSame(1, $this->slips($run)['Tom Teacher']['extra_days']);

        // Nobody sees a draft payslip but the owner.
        $this->switchTo($this->teacher)->fromApp();
        $this->assertSame([], $this->getJson('/api/v1/payroll/mine')->assertOk()->json('data'));
        $this->get('/api/v1/payroll/payslips/'.$tom['id'].'/pdf')->assertNotFound();
        $this->switchTo($this->owner)->fromApp();
        $this->get('/api/v1/payroll/payslips/'.$tom['id'].'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Approve: locked, and each person is told.
        $this->assertSame([], $this->getJson('/api/v1/reports/payroll.totals?from=2026-10-01&to=2026-10-31')->assertOk()->json('rows'), 'Drafts are not counted.');
        $this->postJson("/api/v1/payroll/runs/$run/approve")->assertOk();
        $this->postJson("/api/v1/payroll/runs/$run/approve")->assertUnprocessable()->assertJsonPath('errors.run.0', 'This payroll is approved and locked.');
        // The owner's payroll totals report: the same totals as the approved month.
        $shown = $this->getJson("/api/v1/payroll/runs/$run")->assertOk()->json();
        $totals = $this->getJson('/api/v1/reports/payroll.totals?from=2026-10-01&to=2026-10-31')->assertOk();
        $this->assertGreaterThan(0, $shown['people']);
        $this->assertSame([[$shown['name'], (string) $shown['people'], $shown['gross'].' KES', $shown['deductions'].' KES', $shown['net'].' KES']],
            array_map(fn (array $r): array => [$r[0], $r[1], str_replace(',', '', $r[2]), str_replace(',', '', $r[3]), str_replace(',', '', $r[4])], $totals->json('rows')));
        $this->assertSame([], $this->getJson('/api/v1/reports/payroll.totals?from=2026-11-01&to=2026-11-30')->json('rows'));
        $this->putJson('/api/v1/payroll/payslips/'.$tom['id'], ['extra_days' => 0])->assertUnprocessable();
        $this->postJson("/api/v1/payroll/runs/$run/refresh")->assertUnprocessable();
        $this->deleteJson("/api/v1/payroll/runs/$run")->assertUnprocessable();
        $this->assertSame(['Your leave is approved', 'Your payslip is ready'], $this->inSchool($this->school, fn (): array => UserNotification::query()
            ->where('user_id', $this->teacher->id)->pluck('title')->all()));

        // The leave inside the paid month can no longer be cancelled.
        $this->switchTo($this->principal)->fromApp();
        $this->postJson("/api/v1/leave/$leave/cancel")->assertUnprocessable()
            ->assertJsonPath('errors.request.0', 'Pay for these days is already approved; it cannot be cancelled now.');

        // Each person sees only their own payslip.
        $this->switchTo($this->teacher)->fromApp();
        $mine = $this->getJson('/api/v1/payroll/mine')->assertOk()->json('data');
        $this->assertSame([['October 2026', '45571.43']], array_map(fn (array $s): array => [$s['month'], $s['net']], $mine));
        $this->get('/api/v1/payroll/payslips/'.$tom['id'].'/pdf')->assertOk();
        $this->get('/api/v1/payroll/payslips/'.$ann['id'].'/pdf')->assertNotFound();
    }

    public function test_deductions_bigger_than_the_pay_block_approval(): void
    {
        $this->actingAs($this->owner)->fromApp();
        $loan = $this->postJson('/api/v1/payroll/items', ['name' => 'Loan', 'kind' => 'deduction', 'method' => 'fixed', 'value' => '60000',
            'cap' => null, 'for_everyone' => false])->json('id');
        $this->putJson('/api/v1/payroll/staff/'.$this->member($this->teacher), ['basic' => '50000', 'on_payroll' => true,
            'items' => [['item' => $loan, 'excluded' => false, 'value' => null]]])->assertOk();
        $run = $this->postJson('/api/v1/payroll/runs', ['year' => 2026, 'month' => 10])->json('id');
        $this->assertSame('-10000.00', $this->slips($run)['Tom Teacher']['net']);
        $this->postJson("/api/v1/payroll/runs/$run/approve")->assertUnprocessable()
            ->assertJsonPath('errors.run.0', 'Tom Teacher: deductions are more than the pay. Fix it before approving.');

        // A smaller amount for this person only. One cent below zero is still blocked; exactly zero is fine.
        $loanFor = fn (string $value) => $this->putJson('/api/v1/payroll/staff/'.$this->member($this->teacher), ['basic' => '50000', 'on_payroll' => true,
            'items' => [['item' => $loan, 'excluded' => false, 'value' => $value]]])->assertOk();
        $loanFor('50000.01');
        $this->postJson("/api/v1/payroll/runs/$run/refresh")->assertOk();
        $this->assertSame('-0.01', $this->slips($run)['Tom Teacher']['net']);
        $this->postJson("/api/v1/payroll/runs/$run/approve")->assertUnprocessable();
        $loanFor('50000');
        $this->postJson("/api/v1/payroll/runs/$run/refresh")->assertOk();
        $this->assertSame('0.00', $this->slips($run)['Tom Teacher']['net']);
        $this->postJson("/api/v1/payroll/runs/$run/approve")->assertOk();
    }

    public function test_an_empty_payroll_and_taking_people_off(): void
    {
        $this->actingAs($this->owner)->fromApp();
        $run = $this->postJson('/api/v1/payroll/runs', ['year' => 2026, 'month' => 9])->json('id');
        $this->postJson("/api/v1/payroll/runs/$run/approve")->assertUnprocessable()->assertJsonPath('errors.run.0', 'Nobody is on this payroll. Set staff pay first.');

        $this->setUpPay();
        $this->postJson("/api/v1/payroll/runs/$run/refresh")->assertOk();
        $this->assertCount(2, $this->slips($run));
        $this->putJson('/api/v1/payroll/staff/'.$this->member($this->accountant), ['basic' => '40000', 'on_payroll' => false, 'items' => []])->assertOk();
        $this->postJson("/api/v1/payroll/runs/$run/refresh")->assertOk();
        $this->assertSame(['Tom Teacher'], array_keys($this->slips($run)));
        // A draft can be thrown away.
        $this->deleteJson("/api/v1/payroll/runs/$run")->assertOk();
        $this->assertSame([], $this->getJson('/api/v1/payroll/runs')->json('data'));
    }

    public function test_ethiopian_money_months(): void
    {
        $hope = $this->makeSchool(['calendar' => 'ethiopian', 'timezone' => 'Africa/Addis_Ababa', 'currency' => 'ETB']);
        $desk = app(PayrollDesk::class);
        // Meskerem 2019 E.C. = 11 September to 10 October 2026; Nehase 2018 takes Pagume: 7 August to 10 September 2026.
        $this->assertSame(['2026-09-11', '2026-10-10'], $desk->bounds($hope, 2019, 1));
        $this->assertSame(['2026-08-07', '2026-09-10'], $desk->bounds($hope, 2018, 12));
        $this->assertSame([2019, 2], $desk->thisMonth($hope), '20 October 2026 is in Tikimt 2019.');
    }

    public function test_the_module_switched_off(): void
    {
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'payroll', false);
        $this->actingAs($this->owner)->fromApp();
        $this->getJson('/api/v1/payroll/runs')->assertForbidden();
        $this->actingAs($this->teacher)->fromApp();
        $this->getJson('/api/v1/payroll/mine')->assertForbidden();
    }
}
