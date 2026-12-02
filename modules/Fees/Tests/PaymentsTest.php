<?php

declare(strict_types=1);

namespace Modules\Fees\Tests;

use App\Access\DefaultRoles;
use App\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\PaymentAllocation;
use Modules\Fees\Models\StudentCharge;
use Modules\Fees\Receipts;
use Modules\Fees\Tests\Concerns\FeeScenario;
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

    /** Every charge's "paid" equals what its live (not void) payments gave it. */
    private function assertBooksAddUp(): void
    {
        $this->inSchool($this->school, function (): void {
            foreach (StudentCharge::query()->get() as $charge) {
                $given = (int) PaymentAllocation::query()->where('student_charge_id', $charge->id)
                    ->whereIn('payment_id', Payment::query()->whereNull('voided_at')->select('id'))->sum('amount');
                $this->assertSame($given, $charge->paid, $charge->description);
                $this->assertLessThanOrEqual($charge->amount - $charge->discount, $charge->paid);
            }
        });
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
