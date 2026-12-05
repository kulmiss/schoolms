<?php

declare(strict_types=1);

namespace Modules\Fees\Tests;

use App\Access\DefaultRoles;
use App\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Fees\Models\Payment;
use Modules\Fees\Receipts;
use Modules\Fees\Tests\Concerns\FeeScenario;
use Modules\Fraud\Models\FraudAlert;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Tests\TestCase;

final class PaymentsTest extends TestCase
{
    use FeeScenario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
        // Term 1 15,000.00 (due 2026-09-05), Term 2 15,000.50, Term 3 14,999.50: 45,000.00 each.
        $this->terms()->assertOk();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function pay(string $name, string $amount, array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/fees/students/'.$this->students[$name].'/payments',
            $extra + ['amount' => $amount, 'method' => 'cash', 'paid_on' => '2026-10-20']);
    }

    public function test_a_payment_pays_the_oldest_debt_first_with_running_receipt_numbers(): void
    {
        $this->pay('Amina', '20000')->assertCreated()->assertJsonPath('receipt_no', 'MAIN-000001')
            ->assertJsonPath('amount', '20000.00')->assertJsonPath('balance_after', '25000.00');
        $this->pay('Brian', '0.50')->assertCreated()->assertJsonPath('receipt_no', 'MAIN-000002');

        $charges = $this->account('Amina');
        $this->assertSame(['15000.00', '5000.00', '0.00'], [$charges['Tuition · Term 1']['paid'], $charges['Tuition · Term 2']['paid'],
            $charges['Tuition · Term 3']['paid']]);
        $this->getJson('/api/v1/fees/students/'.$this->students['Amina'])
            ->assertJsonPath('totals.paid', '20000.00')->assertJsonPath('totals.balance', '25000.00')->assertJsonPath('totals.overdue', '0.00')
            ->assertJsonPath('payments.0.receipt_no', 'MAIN-000001');
        $this->assertBooksAddUp();
    }

    public function test_the_cashier_may_choose_what_is_paid(): void
    {
        $term3 = $this->charge('Amina', 'Tuition · Term 3')->ulid;
        $term1 = $this->charge('Amina', 'Tuition · Term 1')->ulid;
        $this->pay('Amina', '1000', ['split' => [['charge' => $term3, 'amount' => '600'], ['charge' => $term1, 'amount' => '300']]])
            ->assertJsonValidationErrors('split');
        $this->pay('Amina', '1000', ['split' => [['charge' => $term3, 'amount' => '15000']]])->assertJsonValidationErrors('split.0.amount');
        $this->pay('Amina', '1000', ['split' => [['charge' => $this->charge('Brian', 'Tuition · Term 3')->ulid, 'amount' => '1000']]])
            ->assertJsonValidationErrors('split.0.charge');
        $this->pay('Amina', '1000', ['split' => [['charge' => $term3, 'amount' => '500'], ['charge' => $term3, 'amount' => '500']]])
            ->assertJsonValidationErrors('split.1.charge');

        $this->pay('Amina', '1000', ['split' => [['charge' => $term3, 'amount' => '700'], ['charge' => $term1, 'amount' => '300']]])->assertCreated();
        $charges = $this->account('Amina');
        $this->assertSame(['300.00', '700.00'], [$charges['Tuition · Term 1']['paid'], $charges['Tuition · Term 3']['paid']]);
        // Failed attempts used no receipt number.
        $this->inSchool($this->school, fn () => $this->assertSame(['MAIN-000001'], Payment::query()->pluck('receipt_no')->all()));
        $this->assertBooksAddUp();
    }

    public function test_paying_more_than_owed_and_wrong_details_are_refused(): void
    {
        $this->pay('Amina', '45000.01')->assertJsonPath('errors.amount.0', 'This is more than the student owes (45,000.00 KES).');
        $this->pay('Amina', '0')->assertJsonValidationErrors('amount');
        $this->pay('Amina', '10.001')->assertJsonValidationErrors('amount');
        $this->pay('Amina', '100', ['method' => 'bank'])->assertJsonValidationErrors('reference');
        $this->pay('Amina', '100', ['method' => 'cheque'])->assertJsonValidationErrors('method');
        $this->pay('Amina', '100', ['paid_on' => '2026-10-21'])->assertJsonValidationErrors('paid_on');
        $this->pay('Amina', '100', ['paid_on' => '2026-09-18'])->assertJsonValidationErrors('paid_on');
        $this->pay('Amina', '100', ['paid_on' => '2026-09-19', 'method' => 'mobile', 'reference' => ' QK12AB '])->assertCreated()
            ->assertJsonPath('reference', 'QK12AB')->assertJsonPath('method', 'mobile');
        $this->pay('Amina', '44900')->assertCreated()->assertJsonPath('balance_after', '0.00');
        $this->pay('Amina', '0.01')->assertJsonPath('errors.amount.0', 'This is more than the student owes (0.00 KES).');
    }

    public function test_a_void_receipt_gives_the_money_back_and_keeps_its_number(): void
    {
        $payment = $this->pay('Amina', '20000')->json('id');
        $this->postJson("/api/v1/fees/payments/$payment/void", ['reason' => ''])->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/fees/payments/$payment/void", ['reason' => 'Wrong student'])->assertOk()
            ->assertJsonPath('voided.reason', 'Wrong student');
        $this->postJson("/api/v1/fees/payments/$payment/void", ['reason' => 'Again'])->assertJsonValidationErrors('reason');

        $this->getJson('/api/v1/fees/students/'.$this->students['Amina'])->assertJsonPath('totals.paid', '0.00')
            ->assertJsonPath('payments.0.voided.reason', 'Wrong student');
        $this->pay('Amina', '100')->assertJsonPath('receipt_no', 'MAIN-000002');
        $this->assertBooksAddUp();

        $this->get("/api/v1/fees/payments/$payment/receipt")->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="main-000001.pdf"');
    }

    public function test_dashboards_count_money_received_per_day_and_follow_voids(): void
    {
        $cash = $this->pay('Amina', '20000', ['paid_on' => '2026-10-19'])->assertCreated()->json('id');
        $this->pay('Brian', '0.50', ['paid_on' => '2026-10-19', 'method' => 'mobile', 'reference' => 'QK12AB'])->assertCreated();
        $this->pay('Brian', '300')->assertCreated();

        $expected = [
            '2026-10-19' => ['receipts' => 2, 'received' => 2000050, 'method:cash received' => 2000000, 'method:mobile received' => 50],
            '2026-10-20' => ['receipts' => 1, 'received' => 30000, 'method:cash received' => 30000],
        ];
        $this->assertSame($expected, $this->moneyDays('2026-10-01', '2026-10-20'));

        // A void on a past day: that day is counted again, without the receipt.
        $this->postJson("/api/v1/fees/payments/$cash/void", ['reason' => 'Wrong student'])->assertOk();
        $expected['2026-10-19'] = ['receipts' => 1, 'received' => 50, 'method:mobile received' => 50];
        $this->assertSame($expected, $this->moneyDays('2026-10-01', '2026-10-20'));
    }

    public function test_the_dashboard_shows_money_to_those_who_see_fees(): void
    {
        $this->pay('Amina', '20000', ['paid_on' => '2026-10-19'])->assertCreated();
        $this->pay('Brian', '300')->assertCreated();
        // The last 30 days start on 21 September: 0.50 that day is in, 0.25 the day before is not.
        $this->pay('Brian', '0.50', ['paid_on' => '2026-09-21'])->assertCreated();
        $this->pay('Brian', '0.25', ['paid_on' => '2026-09-20'])->assertCreated();
        $boxes = collect($this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('currency', 'KES')->json('widgets'))
            ->filter(fn (array $w): bool => str_starts_with($w['key'], 'fees.'))->keyBy('key');
        $this->assertSame(['fees.money', 'fees.months', 'fees.classes'], $boxes->keys()->all());

        // Same numbers as "Collected vs owed": 20,300.75 of 90,000.00 = 22.6% (22.55... half up).
        $report = $this->getJson('/api/v1/fees/collection')->assertOk()->json('totals');
        $this->assertSame(['20300.75', '22.6'], [$report['collected'], $report['rate']]);
        $items = array_column($boxes['fees.money']['items'], 'value', 'label');
        $this->assertSame(['fees.dash.today' => 30000, 'fees.dash.last30' => 2030050, 'fees.dash.collectedShare' => 22.6,
            'fees.dash.overdue' => (int) round((float) $report['overdue'] * 100)], $items);

        $months = $boxes['fees.months'];
        $this->assertSame(['2025-11', '2026-10'], [$months['labels'][0], $months['labels'][11]]);
        $this->assertCount(12, $months['labels']);
        $this->assertSame([2030000, 75], [$months['series'][0]['values'][11], $months['series'][0]['values'][10]]);
        $this->assertSame(0, array_sum($months['series'][1]['values']));

        $classes = $this->getJson('/api/v1/fees/collection')->json('classes');
        $this->assertSame(array_column($classes, 'name'), $boxes['fees.classes']['labels']);
        $this->assertSame([2030075], $boxes['fees.classes']['series'][0]['values']);

        // A new payment shows on the next load (nothing kept from the last one).
        $this->pay('Amina', '100')->assertCreated();
        $again = collect($this->getJson('/api/v1/dashboard')->json('widgets'))->keyBy('key');
        $this->assertSame(40000, $again['fees.money']['items'][0]['value']);
        $this->assertSame([2040075], $again['fees.classes']['series'][0]['values']);

        // A teacher does not see fees.
        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp();
        $this->assertSame([], collect($this->getJson('/api/v1/dashboard')->json('widgets'))->filter(fn (array $w): bool => str_starts_with($w['key'], 'fees.'))->all());
    }

    public function test_the_third_void_of_the_day_by_one_person_alerts_the_owner(): void
    {
        $ids = [];
        foreach (['100', '200', '300', '400'] as $amount) {
            $ids[] = (string) $this->pay('Amina', $amount)->assertCreated()->json('id');
        }
        $kinds = fn (): array => $this->inSchool($this->school, fn (): array => FraudAlert::query()->pluck('kind')->all());

        // The first void just after midnight in Nairobi (still the day before in UTC): it is today for the school.
        $this->travelTo(CarbonImmutable::parse('2026-10-20 00:30:00', 'Africa/Nairobi'));
        $this->postJson("/api/v1/fees/payments/{$ids[0]}/void", ['reason' => 'Typo'])->assertOk();
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->postJson("/api/v1/fees/payments/{$ids[1]}/void", ['reason' => 'Typo'])->assertOk();
        $this->assertSame([], $kinds());
        $this->postJson("/api/v1/fees/payments/{$ids[2]}/void", ['reason' => 'Typo'])->assertOk();
        $this->assertSame(['many_voids'], $kinds());
        $this->postJson("/api/v1/fees/payments/{$ids[3]}/void", ['reason' => 'Typo'])->assertOk();
        $this->assertSame(['many_voids'], $kinds(), 'Once a day.');
        $this->inSchool($this->school, fn () => $this->assertSame(['count' => 3, 'limit' => 3], FraudAlert::query()->firstOrFail()->details));
    }

    public function test_the_receipt_says_what_was_paid(): void
    {
        $id = $this->pay('Amina', '20000', ['method' => 'bank', 'reference' => 'TX-9'])->json('id');
        $this->get("/api/v1/fees/payments/$id/receipt?paper=R80")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->getJson("/api/v1/fees/payments/$id/receipt?paper=A5")->assertJsonValidationErrors('paper');

        $content = $this->inSchool($this->school, fn () => app(Receipts::class)->content($this->school, Payment::query()->where('ulid', $id)->firstOrFail()));
        $this->assertSame(['MAIN-000001', 'Amina Otieno', 'Grade 1 A', 'Bank', 'TX-9', '20,000.00 KES', '25,000.00 KES'],
            [$content['number'], $content['student'], $content['class'], $content['method'], $content['reference'], $content['total'], $content['balance']]);
        $this->assertSame([['Tuition · Term 1', '15,000.00 KES'], ['Tuition · Term 2', '5,000.00 KES']], $content['lines']);
        $this->assertNull($content['voided']);
    }

    public function test_receipt_numbers_run_per_branch(): void
    {
        $this->inSchool($this->school, function (): void {
            $east = Branch::query()->create(['name' => 'East', 'code' => 'EAST', 'is_main' => false]);
            Enrollment::query()->where('student_id', Student::query()->where('ulid', $this->students['Brian'])->value('id'))->update(['branch_id' => $east->id]);
        });
        $this->pay('Amina', '10')->assertJsonPath('receipt_no', 'MAIN-000001');
        $this->pay('Brian', '10')->assertJsonPath('receipt_no', 'EAST-000001');
        $this->pay('Amina', '10')->assertJsonPath('receipt_no', 'MAIN-000002');
    }

    public function test_rights_and_schools_stay_apart(): void
    {
        $id = $this->pay('Amina', '100')->json('id');

        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->actingAs($accountant)->postJson('/api/v1/fees/students/'.$this->students['Brian'].'/payments',
            ['amount' => '100', 'method' => 'cash', 'paid_on' => '2026-10-20'])->assertCreated();

        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $this->actingAs($principal)->postJson('/api/v1/fees/students/'.$this->students['Brian'].'/payments',
            ['amount' => '100', 'method' => 'cash', 'paid_on' => '2026-10-20'])->assertForbidden();
        $this->actingAs($principal)->get("/api/v1/fees/payments/$id/receipt")->assertOk();

        $vice = $this->withRole($this->school, DefaultRoles::VICE_PRINCIPAL);
        $this->actingAs($vice)->postJson("/api/v1/fees/payments/$id/void", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($principal)->postJson("/api/v1/fees/payments/$id/void", ['reason' => 'x'])->assertOk();

        $stranger = $this->withRole($this->makeSchool(), DefaultRoles::OWNER);
        $this->actingAs($stranger)->get("/api/v1/fees/payments/$id/receipt")->assertNotFound();
        $this->actingAs($stranger)->postJson('/api/v1/fees/students/'.$this->students['Amina'].'/payments',
            ['amount' => '100', 'method' => 'cash', 'paid_on' => '2026-10-20'])->assertNotFound();
    }

    public function test_no_date_beyond_today_in_the_school_time_zone(): void
    {
        // 23:30 in Nairobi is still the 20th there, the 20th in UTC too; 00:30 the 21st is "today" in Nairobi only.
        $this->travelTo(CarbonImmutable::parse('2026-10-21 00:30:00', 'Africa/Nairobi'));
        $this->pay('Amina', '10', ['paid_on' => '2026-10-21'])->assertCreated();
    }
}
