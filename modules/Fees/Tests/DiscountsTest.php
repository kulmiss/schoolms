<?php

declare(strict_types=1);

namespace Modules\Fees\Tests;

use App\Access\DefaultRoles;
use App\Models\Plan;
use App\Settings\SchoolSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Fees\Models\ChargeDiscount;
use Modules\Fees\Models\StudentCharge;
use Modules\Fees\Tests\Concerns\FeeScenario;
use Modules\Students\Models\Family;
use Modules\Students\Models\Student;
use Tests\TestCase;

final class DiscountsTest extends TestCase
{
    use FeeScenario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
        // Discounts and late fees are in the Basic and Pro plans.
        $this->school->update(['plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        // Term 1 15,000.00 (due 2026-09-05), Term 2 15,000.50 (2027-01-05), Term 3 14,999.50 (2027-04-20).
        $this->terms()->assertOk();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function give(string $name, string $kind, string $value, array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/fees/students/'.$this->students[$name].'/discounts', $extra + ['year' => $this->year, 'name' => 'Bursary',
            'kind' => $kind, 'value' => $value, 'types' => [$this->tuition], 'reason' => 'Family need']);
    }

    /**
     * @return list<string> discount of Term 1, 2, 3
     */
    private function discounts(string $name): array
    {
        $a = $this->account($name);

        return [$a['Tuition · Term 1']['discount'], $a['Tuition · Term 2']['discount'], $a['Tuition · Term 3']['discount']];
    }

    private function pay(string $name, string $amount): string
    {
        return (string) $this->postJson('/api/v1/fees/students/'.$this->students[$name].'/payments',
            ['amount' => $amount, 'method' => 'cash', 'paid_on' => '2026-10-20'])->assertCreated()->json('id');
    }

    /**
     * @param  array<string, string>  $births  first name => date of birth
     */
    private function family(array $births): void
    {
        $this->inSchool($this->school, function () use ($births): void {
            $family = Family::query()->create(['name' => 'Otieno']);
            foreach ($births as $name => $born) {
                Student::query()->where('ulid', $this->students[$name])->firstOrFail()->update(['family_id' => $family->id, 'date_of_birth' => $born]);
            }
        });
    }

    private function siblingRule(string $second, string $third = '15', string $fourth = '20'): TestResponse
    {
        return $this->putJson('/api/v1/fees/rules/sibling', ['second' => $second, 'third' => $third, 'fourth' => $fourth, 'types' => [$this->tuition]]);
    }

    public function test_a_percentage_scholarship_takes_off_each_fee_exactly(): void
    {
        $this->give('Amina', 'percent', '50')->assertCreated()->assertJsonPath('value', '50')->assertJsonPath('types.0.name', 'Tuition');
        // 50% of 15,000.50 = 7,500.25; of 14,999.50 = 7,499.75.
        $this->assertSame(['7500.00', '7500.25', '7499.75'], $this->discounts('Amina'));
        $this->getJson('/api/v1/fees/students/'.$this->students['Amina'])
            ->assertJsonPath('totals.discount', '22500.00')->assertJsonPath('totals.balance', '22500.00')->assertJsonPath('discounts.0.name', 'Bursary');
        $this->assertSame(['0.00', '0.00', '0.00'], $this->discounts('Brian'));

        $this->give('Amina', 'percent', '100.01')->assertJsonValidationErrors('value');
        $this->give('Amina', 'percent', '0')->assertJsonValidationErrors('value');
        $this->give('Amina', 'percent', '12.345')->assertJsonValidationErrors('value');
        $this->give('Amina', 'percent', '10', ['types' => []])->assertJsonValidationErrors('types');
        $this->give('Amina', 'percent', '10', ['reason' => ''])->assertJsonValidationErrors('reason');
    }

    public function test_a_fixed_amount_goes_to_the_oldest_fee_first_and_discounts_add_up(): void
    {
        $this->give('Amina', 'fixed', '20000')->assertCreated();
        $this->assertSame(['15000.00', '5000.00', '0.00'], $this->discounts('Amina'));

        // A 10% scholarship as well: percentages first, then the fixed amount fills what is left (D106, D107).
        $this->give('Amina', 'percent', '10', ['name' => 'Merit'])->assertCreated();
        $this->assertSame(['15000.00', '8000.05', '1499.95'], $this->discounts('Amina'));
    }

    public function test_a_discount_never_gives_back_money_already_paid(): void
    {
        $payment = $this->pay('Amina', '15000');
        $this->give('Amina', 'percent', '50')->assertCreated();
        // Term 1 is fully paid: nothing comes off it (D105).
        $this->assertSame(['0.00', '7500.25', '7499.75'], $this->discounts('Amina'));

        // The receipt is voided: Term 1 is unpaid again and gets its discount.
        $this->postJson("/api/v1/fees/payments/$payment/void", ['reason' => 'Wrong'])->assertOk();
        $this->assertSame(['7500.00', '7500.25', '7499.75'], $this->discounts('Amina'));

        // Paying the rest and ending the discount: what was discounted is owed again; payments stay.
        $this->pay('Amina', '22500');
        $discount = $this->getJson('/api/v1/fees/students/'.$this->students['Amina'])->json('discounts.0.id');
        $this->postJson("/api/v1/fees/discounts/$discount/end", ['reason' => 'Bursary over'])->assertOk()->assertJsonPath('ended.reason', 'Bursary over');
        $this->getJson('/api/v1/fees/students/'.$this->students['Amina'])->assertJsonPath('totals.paid', '22500.00')
            ->assertJsonPath('totals.discount', '0.00')->assertJsonPath('totals.balance', '22500.00');
        $this->postJson("/api/v1/fees/discounts/$discount/end", ['reason' => 'Again'])->assertJsonValidationErrors('reason');
    }

    public function test_the_sibling_rule_follows_the_family(): void
    {
        $this->students['Chebet'] = $this->admit('Chebet', '2026-09-01');
        // Brian is the oldest and pays full; Amina is second (10%), Chebet third (15%).
        $this->family(['Brian' => '2016-01-01', 'Amina' => '2018-05-05', 'Chebet' => '2019-09-09']);
        $this->siblingRule('10')->assertOk()->assertJsonPath('sibling.second', '10')->assertJsonPath('sibling.types', [$this->tuition]);

        $this->assertSame(['0.00', '0.00', '0.00'], $this->discounts('Brian'));
        $this->assertSame(['1500.00', '1500.05', '1499.95'], $this->discounts('Amina'));
        $this->assertSame(['2250.00', '2250.08', '2249.93'], $this->discounts('Chebet'));

        // With a 50% scholarship as well, Amina gets 60% (D106).
        $this->give('Amina', 'percent', '50')->assertCreated();
        $this->assertSame(['9000.00', '9000.30', '8999.70'], $this->discounts('Amina'));

        // Brian leaves: Amina is now the oldest studying here and pays full on the sibling side.
        $this->postJson("/api/v1/students/{$this->students['Brian']}/leave", ['left_on' => '2026-10-20', 'reason' => 'Moved'])->assertOk();
        $this->assertSame(['7500.00', '7500.25', '7499.75'], $this->discounts('Amina'));
        $this->assertSame(['1500.00', '1500.05', '1499.95'], $this->discounts('Chebet'));
    }

    public function test_only_the_owner_sets_the_sibling_rule_and_only_owner_or_principal_give_discounts(): void
    {
        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $this->actingAs($principal)->putJson('/api/v1/fees/rules/sibling', ['second' => '10', 'third' => '0', 'fourth' => '0', 'types' => [$this->tuition]])
            ->assertForbidden();
        $this->actingAs($principal)->postJson('/api/v1/fees/students/'.$this->students['Amina'].'/discounts', ['year' => $this->year, 'name' => 'Staff child',
            'kind' => 'percent', 'value' => '25', 'types' => [$this->tuition], 'reason' => 'Teacher\'s child'])->assertCreated();

        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->actingAs($accountant)->postJson('/api/v1/fees/students/'.$this->students['Amina'].'/discounts', ['year' => $this->year, 'name' => 'x',
            'kind' => 'percent', 'value' => '25', 'types' => [$this->tuition], 'reason' => 'x'])->assertForbidden();
        $this->actingAs($accountant)->getJson('/api/v1/fees/rules')->assertOk();

        $this->actingAs($this->owner)->putJson('/api/v1/fees/rules/sibling', ['second' => '101', 'third' => '0', 'fourth' => '0', 'types' => [$this->tuition]])
            ->assertJsonValidationErrors('second');
        $this->siblingRule('10', '0', '0')->assertOk();
        $this->putJson('/api/v1/fees/rules/sibling', ['second' => '10', 'third' => '0', 'fourth' => '0', 'types' => []])->assertJsonValidationErrors('types');
    }

    public function test_late_fees_are_added_once_and_can_be_waived_with_a_reason(): void
    {
        $this->putJson('/api/v1/fees/rules/late-fee', ['kind' => 'fixed', 'value' => '500', 'grace_days' => 7])->assertOk()
            ->assertJsonPath('late_fee', ['kind' => 'fixed', 'value' => '500.00', 'grace_days' => 7]);
        $this->pay('Brian', '15000');

        // Today 2026-10-20: Amina's Term 1 (due 2026-09-05) is late; Brian paid his.
        $this->postJson('/api/v1/fees/late-fees/apply')->assertOk()->assertJsonPath('added', 1);
        $this->postJson('/api/v1/fees/late-fees/apply')->assertOk()->assertJsonPath('added', 0);
        $late = $this->account('Amina')['Late fee · Tuition · Term 1'];
        $this->assertSame(['500.00', true, false], [$late['amount'], $late['late_fee'], $late['by_hand']]);
        $this->assertArrayNotHasKey('Late fee · Tuition · Term 1', $this->account('Brian'));

        // The accountant waives it with a reason; it never comes back.
        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $id = $this->charge('Amina', 'Late fee · Tuition · Term 1')->ulid;
        $this->actingAs($accountant)->postJson("/api/v1/fees/charges/$id/waive", ['reason' => ''])->assertJsonValidationErrors('reason');
        $this->actingAs($accountant)->postJson("/api/v1/fees/charges/$id/waive", ['reason' => 'Parent was ill'])->assertOk();
        $this->actingAs($this->owner)->postJson('/api/v1/fees/late-fees/apply')->assertJsonPath('added', 0);
        $this->assertSame('Parent was ill', $this->account('Amina')['Late fee · Tuition · Term 1']['cancelled']['reason']);
        $termOne = $this->charge('Amina', 'Tuition · Term 1')->ulid;
        $this->postJson("/api/v1/fees/charges/$termOne/waive", ['reason' => 'x'])->assertJsonValidationErrors('charge');
    }

    public function test_a_percentage_late_fee_and_the_hourly_job(): void
    {
        $this->putJson('/api/v1/fees/rules/late-fee', ['kind' => 'percent', 'value' => '10', 'grace_days' => 60])->assertOk();
        // 2026-09-05 + 60 days = 2026-11-04: not yet.
        $this->artisan('fees:late-fees')->assertSuccessful();
        $this->inSchool($this->school, fn () => $this->assertSame(0, StudentCharge::query()->whereNotNull('late_for_charge_id')->count()));

        $this->travelTo(CarbonImmutable::parse('2026-11-05 00:30:00', 'Africa/Nairobi'));
        $this->artisan('fees:late-fees')->assertSuccessful();
        $this->artisan('fees:late-fees')->assertSuccessful();
        $this->inSchool($this->school, fn () => $this->assertSame([150000, 150000],
            StudentCharge::query()->whereNotNull('late_for_charge_id')->orderBy('id')->pluck('amount')->all()));

        // Off again: nothing more.
        $this->putJson('/api/v1/fees/rules/late-fee', ['kind' => 'off', 'grace_days' => 7])->assertOk()->assertJsonPath('late_fee.value', null);
        $this->putJson('/api/v1/fees/rules/late-fee', ['kind' => 'fixed', 'value' => '0', 'grace_days' => 7])->assertJsonValidationErrors('value');
    }

    public function test_free_plan_schools_have_no_discounts_or_late_fees(): void
    {
        $this->school->update(['plan_id' => Plan::query()->where('key', 'free')->value('id')]);
        $this->give('Amina', 'percent', '50')->assertForbidden();
        $this->getJson('/api/v1/fees/rules')->assertForbidden();
        $this->inSchool($this->school, fn () => app(SchoolSettings::class)
            ->update(['fees.late_fee_kind' => 'fixed', 'fees.late_fee_value' => 100]));
        $this->artisan('fees:late-fees')->assertSuccessful();
        $this->inSchool($this->school, fn () => $this->assertSame(0, StudentCharge::query()->whereNotNull('late_for_charge_id')->count()));
    }

    public function test_plan_changes_keep_discounts_right(): void
    {
        $this->give('Amina', 'percent', '50')->assertCreated();
        $plan = $this->getJson('/api/v1/fees/setup')->json('plans.0.instalments');
        $this->plan([['Term 1', '15000', '2026-09-05', $plan[0]['id']], ['Term 2', '16000', '2027-01-05', $plan[1]['id']],
            ['Term 3', '14999.5', '2027-04-20', $plan[2]['id']]])->assertOk();
        $this->assertSame(['7500.00', '8000.00', '7499.75'], $this->discounts('Amina'));

        // A discounted, unpaid fee may be cancelled; its discount goes with it.
        $term3 = $this->charge('Amina', 'Tuition · Term 3');
        $this->postJson("/api/v1/fees/charges/$term3->ulid/cancel", ['reason' => 'Left at Easter'])->assertOk();
        $this->inSchool($this->school, fn () => $this->assertSame(0, ChargeDiscount::query()->where('student_charge_id', $term3->id)->count()));
        $this->getJson('/api/v1/fees/students/'.$this->students['Amina'])->assertJsonPath('totals.discount', '15500.00');
    }
}
