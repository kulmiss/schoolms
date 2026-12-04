<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Access\DefaultRoles;
use App\Billing\Mail\SendBillingMail;
use App\Billing\PlatformSettings;
use App\Billing\PriceRegions;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\PlatformAuditEntry;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\User;
use App\Schools\PlanLimits;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

final class BillingTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['name' => 'Hillside', 'country' => 'KE', 'plan_id' => $this->plan('free')->id]);
        $this->inSchool($this->school, fn () => Branch::factory()->create(['is_main' => true, 'code' => 'MAIN']));
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER, User::factory()->create(['email' => 'owner@hillside.test']));
    }

    private function plan(string $key): Plan
    {
        return Plan::query()->where('key', $key)->firstOrFail();
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['platform_role' => $role, 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function activate(School $school, array $body, string $role = 'billing'): TestResponse
    {
        return $this->switchTo($this->staff($role))->fromApp()
            ->postJson("/api/v1/platform/schools/{$school->ulid}/billing/activate", $body + ['reason' => 'Paid by bank']);
    }

    private function invoice(string $number): PlatformInvoice
    {
        return $this->context()->bypass(fn (): PlatformInvoice => PlatformInvoice::query()->where('number', $number)->firstOrFail());
    }

    public function test_default_prices_and_regions_match_the_approved_table(): void
    {
        $basic = $this->plan('basic');
        $pro = $this->plan('pro');
        $free = $this->plan('free');

        $this->assertSame([9900, 4900, 2500], [$basic->monthlyPrice('A'), $basic->monthlyPrice('B'), $basic->monthlyPrice('C')]);
        $this->assertSame([24900, 12900, 6900], [$pro->monthlyPrice('A'), $pro->monthlyPrice('B'), $pro->monthlyPrice('C')]);
        $this->assertSame([9900, 4900, 2500], [$pro->packPrice('A'), $pro->packPrice('B'), $pro->packPrice('C')]);
        $this->assertNull($basic->packPrice('C'));
        $this->assertNull($free->monthlyPrice('C'));

        $regions = app(PriceRegions::class);
        // High income, upper-middle (incl. the July 2026 moves), and the rest.
        $this->assertSame(['A', 'A', 'A', 'B', 'B', 'B', 'C', 'C', 'C', 'C', 'C'], array_map($regions->of(...), ['US', 'AE', 'gb', 'ZA', 'PH', 'VN', 'KE', 'ET', 'NG', null, '']));
    }

    public function test_a_quote_uses_the_school_region_the_period_and_packs(): void
    {
        $this->switchTo($this->staff('billing'))->fromApp()
            ->postJson("/api/v1/platform/schools/{$this->school->ulid}/billing/quote", ['plan' => 'pro', 'period' => 'term', 'packs' => 2])
            ->assertOk()
            ->assertJsonPath('region', 'C')
            ->assertJsonPath('lines.0.amount', 26220)
            ->assertJsonPath('lines.1.quantity', 2)
            ->assertJsonPath('lines.1.unit', 9500)
            ->assertJsonPath('lines.1.amount', 19000)
            ->assertJsonPath('subtotal', 45220)
            ->assertJsonPath('tax', 0)
            ->assertJsonPath('total', 45220)
            ->assertJsonPath('starts_on', '2026-12-10')
            ->assertJsonPath('ends_on', '2027-04-09');

        $us = $this->makeSchool(['country' => 'US', 'timezone' => 'America/New_York']);
        $this->postJson("/api/v1/platform/schools/{$us->ulid}/billing/quote", ['plan' => 'basic', 'period' => 'yearly'])
            ->assertOk()->assertJsonPath('region', 'A')->assertJsonPath('total', 99000)
            // 09:00 in Nairobi is 01:00 in New York: the same day.
            ->assertJsonPath('starts_on', '2026-12-10');
    }

    public function test_tax_is_added_and_half_a_cent_rounds_up(): void
    {
        app(PlatformSettings::class)->setCompany(['name' => 'Kulmiss Ltd', 'address' => 'Nairobi', 'email' => 'billing@kulmiss.test', 'phone' => '', 'tax_id' => 'P051', 'tax_name' => 'VAT', 'tax_rate' => 1250]);

        // 25.00 × 12.5% = 3.125 → 3.13
        $this->switchTo($this->staff('billing'))->fromApp()
            ->postJson("/api/v1/platform/schools/{$this->school->ulid}/billing/quote", ['plan' => 'basic', 'period' => 'monthly'])
            ->assertOk()->assertJsonPath('subtotal', 2500)->assertJsonPath('tax_rate', 1250)->assertJsonPath('tax_name', 'VAT')
            ->assertJsonPath('tax', 313)->assertJsonPath('total', 2813);
    }

    public function test_activation_makes_an_unpaid_invoice_and_sets_the_plan(): void
    {
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])
            ->assertCreated()
            ->assertJsonPath('number', 'INV-2026-0001')
            ->assertJsonPath('status', 'unpaid')
            ->assertJsonPath('starts_on', '2026-12-10')
            ->assertJsonPath('ends_on', '2027-01-09')
            ->assertJsonPath('due_on', '2026-12-10')
            ->assertJsonPath('total', 2500)
            ->assertJsonPath('total_text', '25.00 USD');

        $school = $this->school->refresh();
        $this->assertSame('basic', $school->plan?->key);
        $this->assertSame('monthly', $school->billing_period);
        $this->assertSame('2027-01-09', $school->plan_ends_on?->toDateString());

        $invoice = $this->invoice('INV-2026-0001');
        // MySQL keeps JSON keys in its own order: compare without order.
        $this->assertEquals(['name' => 'Hillside', 'code' => $school->code, 'country' => 'KE', 'contact' => $this->owner->name, 'email' => 'owner@hillside.test'], $invoice->buyer);
        $this->assertSame('SchoolMS', $invoice->seller['name']);
        $this->assertSame('C', $invoice->region);
        $this->assertSame($school->id, $invoice->school_id);

        Queue::assertPushed(SendBillingMail::class, fn (SendBillingMail $job): bool => $job->invoiceId === $invoice->id && $job->kind === 'invoice');

        $log = PlatformAuditEntry::query()->where('action', 'billing.activated')->sole();
        $this->assertSame('INV-2026-0001', $log->subject_label);
        $this->assertEquals(['old' => 'free', 'new' => 'basic'], $log->changes['plan']);
        $this->assertSame(['new' => 'Paid by bank'], $log->changes['reason']);
    }

    public function test_renewing_the_same_plan_continues_after_the_last_paid_day(): void
    {
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])->assertCreated();
        // Renewed early, yearly this time: no days are lost or paid twice.
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'yearly'])
            ->assertCreated()
            ->assertJsonPath('number', 'INV-2026-0002')
            ->assertJsonPath('starts_on', '2027-01-10')
            ->assertJsonPath('ends_on', '2028-01-09')
            ->assertJsonPath('due_on', '2027-01-10')
            ->assertJsonPath('total', 25000);

        $this->assertSame('2028-01-09', $this->school->refresh()->plan_ends_on?->toDateString());
    }

    public function test_renewing_in_the_grace_days_continues_but_after_them_starts_today(): void
    {
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])->assertCreated();

        // 7th grace day (last paid day 9 Jan): still continues from 10 Jan.
        $this->travelTo(CarbonImmutable::parse('2027-01-16 08:00:00', 'Africa/Nairobi'));
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])
            ->assertCreated()->assertJsonPath('number', 'INV-2027-0001')->assertJsonPath('starts_on', '2027-01-10')->assertJsonPath('ends_on', '2027-02-09');

        // 8 days after the end of that one: a fresh start today.
        $this->travelTo(CarbonImmutable::parse('2027-02-17 08:00:00', 'Africa/Nairobi'));
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])
            ->assertCreated()->assertJsonPath('number', 'INV-2027-0002')->assertJsonPath('starts_on', '2027-02-17');
    }

    public function test_another_plan_or_other_packs_start_today(): void
    {
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'yearly'])->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2027-03-01 10:00:00', 'Africa/Nairobi'));

        $this->activate($this->school, ['plan' => 'pro', 'period' => 'monthly'])
            ->assertCreated()->assertJsonPath('starts_on', '2027-03-01')->assertJsonPath('ends_on', '2027-03-31');

        $this->activate($this->school, ['plan' => 'pro', 'period' => 'monthly', 'packs' => 1])
            ->assertCreated()->assertJsonPath('starts_on', '2027-03-01')->assertJsonPath('total', 6900 + 2500);

        $this->assertSame(1, $this->school->refresh()->plan_packs);
        $this->assertSame(1500, app(PlanLimits::class)->maxStudents($this->school));
    }

    public function test_the_invoice_date_follows_the_school_time_zone(): void
    {
        // 23:30 on 31 Dec in Nairobi is already 1 Jan in Auckland.
        $this->travelTo(CarbonImmutable::parse('2026-12-31 23:30:00', 'Africa/Nairobi'));
        $nz = $this->makeSchool(['country' => 'NZ', 'timezone' => 'Pacific/Auckland']);

        $this->activate($nz, ['plan' => 'basic', 'period' => 'monthly'])
            ->assertCreated()->assertJsonPath('number', 'INV-2027-0001')->assertJsonPath('issued_on', '2027-01-01')
            ->assertJsonPath('total', 9900);
    }

    public function test_what_cannot_be_activated(): void
    {
        $this->activate($this->school, ['plan' => 'free', 'period' => 'monthly'])->assertUnprocessable()->assertJsonValidationErrors('plan');
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly', 'packs' => 1])->assertUnprocessable()->assertJsonValidationErrors('packs');
        $this->activate($this->school, ['plan' => 'pro', 'period' => 'weekly'])->assertUnprocessable()->assertJsonValidationErrors('period');
        $this->activate($this->school, ['plan' => 'pro', 'period' => 'monthly', 'packs' => 201])->assertUnprocessable()->assertJsonValidationErrors('packs');
        $this->activate($this->school, ['plan' => 'pro', 'period' => 'monthly', 'reason' => ''])->assertUnprocessable()->assertJsonValidationErrors('reason');

        $this->plan('basic')->forceFill(['is_active' => false])->save();
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])->assertUnprocessable()->assertJsonValidationErrors('plan');

        $demo = $this->makeSchool(['is_demo' => true]);
        $this->activate($demo, ['plan' => 'pro', 'period' => 'monthly'])->assertUnprocessable()->assertJsonValidationErrors('plan');
        $this->postJson("/api/v1/platform/schools/{$demo->ulid}/billing/quote", ['plan' => 'pro', 'period' => 'monthly'])
            ->assertUnprocessable()->assertJsonPath('message', 'The demo school is not billed.');

        $closed = $this->makeSchool(['status' => School::STATUS_CLOSED]);
        $this->activate($closed, ['plan' => 'pro', 'period' => 'monthly'])->assertStatus(409);

        $this->assertSame(0, $this->context()->bypass(fn (): int => PlatformInvoice::query()->count()));
        $this->assertSame('free', $this->school->refresh()->plan?->key);
    }

    public function test_paying_reopens_a_school_that_became_read_only(): void
    {
        $this->school->forceFill(['status' => School::STATUS_READ_ONLY, 'billing_lapsed_at' => now(), 'plan_id' => $this->plan('basic')->id, 'plan_ends_on' => '2026-11-01'])->save();

        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])->assertCreated()->assertJsonPath('starts_on', '2026-12-10');

        $school = $this->school->refresh();
        $this->assertSame(School::STATUS_ACTIVE, $school->status);
        $this->assertNull($school->billing_lapsed_at);
    }

    public function test_a_school_paused_by_hand_after_running_out_stays_paused(): void
    {
        $this->school->forceFill(['status' => School::STATUS_SUSPENDED, 'billing_lapsed_at' => now(), 'plan_ends_on' => '2026-11-01'])->save();

        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])->assertCreated();

        $this->assertSame(School::STATUS_SUSPENDED, $this->school->refresh()->status);
        $this->assertNull($this->school->billing_lapsed_at);
    }

    public function test_read_only_set_by_hand_stays_read_only(): void
    {
        $this->school->forceFill(['status' => School::STATUS_READ_ONLY])->save();

        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])->assertCreated();

        $this->assertSame(School::STATUS_READ_ONLY, $this->school->refresh()->status);
    }

    public function test_marking_paid_makes_a_receipt_once(): void
    {
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])->assertCreated();
        $invoice = $this->invoice('INV-2026-0001');
        $url = "/api/v1/platform/billing/invoices/{$invoice->ulid}";

        $this->postJson("$url/paid", ['paid_on' => '2026-12-09', 'method' => 'bank'])->assertUnprocessable()->assertJsonValidationErrors('paid_on');
        $this->postJson("$url/paid", ['paid_on' => '2026-12-12', 'method' => 'bank'])->assertUnprocessable()->assertJsonValidationErrors('paid_on');
        $this->postJson("$url/paid", ['paid_on' => '2026-12-10', 'method' => 'gold'])->assertUnprocessable()->assertJsonValidationErrors('method');

        $this->postJson("$url/paid", ['paid_on' => '2026-12-10', 'method' => 'mobile', 'reference' => '  QX81  '])
            ->assertOk()->assertJsonPath('status', 'paid')->assertJsonPath('receipt_number', 'RCT-2026-0001')->assertJsonPath('paid_on', '2026-12-10');

        $this->assertSame('QX81', $this->invoice('INV-2026-0001')->paid_reference);
        Queue::assertPushed(SendBillingMail::class, fn (SendBillingMail $job): bool => $job->kind === 'receipt');

        $this->postJson("$url/paid", ['paid_on' => '2026-12-10', 'method' => 'bank'])->assertStatus(409);
        $this->postJson("$url/void", ['reason' => 'Wrong plan'])->assertStatus(409);
        $this->assertSame('RCT-2026-0001', $this->invoice('INV-2026-0001')->receipt_number);
    }

    public function test_receipt_numbers_follow_the_payment_year(): void
    {
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])->assertCreated();
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])->assertCreated();
        $this->postJson('/api/v1/platform/billing/invoices/'.$this->invoice('INV-2026-0002')->ulid.'/paid', ['paid_on' => '2026-12-10', 'method' => 'bank'])
            ->assertOk()->assertJsonPath('receipt_number', 'RCT-2026-0001');
        $this->travelTo(CarbonImmutable::parse('2027-01-03 10:00:00', 'Africa/Nairobi'));

        $this->postJson('/api/v1/platform/billing/invoices/'.$this->invoice('INV-2026-0001')->ulid.'/paid', ['paid_on' => '2027-01-02', 'method' => 'cash'])
            ->assertOk()->assertJsonPath('receipt_number', 'RCT-2027-0001');
    }

    public function test_an_unpaid_invoice_can_be_voided_but_never_deleted(): void
    {
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])->assertCreated();
        $invoice = $this->invoice('INV-2026-0001');
        $url = "/api/v1/platform/billing/invoices/{$invoice->ulid}";

        $this->postJson("$url/void", ['reason' => 'x'])->assertUnprocessable();
        $this->postJson("$url/void", ['reason' => 'Asked for Pro instead'])->assertOk()->assertJsonPath('status', 'void')->assertJsonPath('void_reason', 'Asked for Pro instead');
        $this->postJson("$url/paid", ['paid_on' => '2026-12-10', 'method' => 'bank'])->assertStatus(409);
        $this->postJson("$url/void", ['reason' => 'Again'])->assertStatus(409);

        // The number is never used again.
        $this->activate($this->school, ['plan' => 'pro', 'period' => 'monthly'])->assertCreated()->assertJsonPath('number', 'INV-2026-0002');

        $this->expectException(LogicException::class);
        $this->inSchool($this->school, fn () => $this->invoice('INV-2026-0001')->delete());
    }

    public function test_platform_roles_and_billing_rights(): void
    {
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])->assertCreated();
        $invoice = $this->invoice('INV-2026-0001');
        $id = $this->school->ulid;

        $matrix = [
            'support' => ['bill' => 403, 'settings' => 403],
            'billing' => ['bill' => 200, 'settings' => 403],
            'owner' => ['bill' => 200, 'settings' => 200],
        ];

        foreach ($matrix as $role => $expect) {
            $this->switchTo($this->staff($role))->fromApp();
            $this->getJson('/api/v1/platform/billing/invoices')->assertStatus($expect['bill']);
            $this->getJson("/api/v1/platform/schools/$id/billing")->assertStatus($expect['bill']);
            $this->postJson("/api/v1/platform/schools/$id/billing/quote", ['plan' => 'pro', 'period' => 'monthly'])->assertStatus($expect['bill']);
            $this->getJson("/api/v1/platform/billing/invoices/{$invoice->ulid}/pdf")->assertStatus($expect['bill']);
            $this->getJson('/api/v1/platform/billing/requests')->assertStatus($expect['bill']);
            $this->getJson('/api/v1/platform/billing/settings')->assertStatus($expect['settings']);
            $this->putJson('/api/v1/platform/billing/regions', ['country' => 'KE', 'region' => 'C'])->assertStatus($expect['settings']);
        }

        // A school owner never reaches the platform area.
        $this->switchTo($this->owner)->fromApp()->getJson('/api/v1/platform/billing/invoices')->assertNotFound();
    }

    public function test_the_invoice_list_filters_and_searches(): void
    {
        $other = $this->makeSchool(['name' => 'Riverside']);
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])->assertCreated();
        $this->activate($other, ['plan' => 'pro', 'period' => 'monthly'])->assertCreated();
        $this->postJson('/api/v1/platform/billing/invoices/'.$this->invoice('INV-2026-0001')->ulid.'/paid', ['paid_on' => '2026-12-10', 'method' => 'bank'])->assertOk();

        $this->getJson('/api/v1/platform/billing/invoices')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.number', 'INV-2026-0002')->assertJsonPath('data.0.school.name', 'Riverside');
        $this->getJson('/api/v1/platform/billing/invoices?status=unpaid')->assertJsonCount(1, 'data')->assertJsonPath('data.0.number', 'INV-2026-0002');
        $this->getJson('/api/v1/platform/billing/invoices?search=hills')->assertJsonCount(1, 'data')->assertJsonPath('data.0.number', 'INV-2026-0001');
        $this->getJson('/api/v1/platform/billing/invoices?search=RCT-2026')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/platform/billing/invoices?search=%25')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/platform/billing/invoices?status=lost')->assertUnprocessable();
    }

    public function test_a_plan_set_by_hand_has_no_end_date(): void
    {
        $this->activate($this->school, ['plan' => 'pro', 'period' => 'monthly', 'packs' => 2])->assertCreated();

        $this->patchJson("/api/v1/platform/schools/{$this->school->ulid}", ['plan' => 'basic', 'reason' => 'Gift for a partner school'])->assertOk()
            ->assertJsonPath('plan_ends_on', null);

        $school = $this->school->refresh();
        $this->assertSame('basic', $school->plan?->key);
        $this->assertNull($school->plan_ends_on);
        $this->assertNull($school->billing_period);
        $this->assertSame(0, $school->plan_packs);
        $this->assertEquals(['old' => '2027-01-09', 'new' => null], PlatformAuditEntry::query()->where('action', 'school.changed')->sole()->changes['ends_on']);
    }

    public function test_company_details_and_tax(): void
    {
        $this->switchTo($this->staff('owner'))->fromApp();
        $body = ['name' => 'Kulmiss Ltd', 'address' => 'Nairobi', 'email' => 'billing@kulmiss.test', 'phone' => '+254700000000', 'tax_id' => 'P051', 'tax_name' => 'VAT', 'tax_rate' => 1600];

        $this->putJson('/api/v1/platform/billing/settings', ['tax_rate' => 5001] + $body)->assertUnprocessable()->assertJsonValidationErrors('tax_rate');
        $this->putJson('/api/v1/platform/billing/settings', ['email' => 'no'] + $body)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->putJson('/api/v1/platform/billing/settings', $body)->assertOk()->assertJsonPath('company.tax_rate', 1600)->assertJsonPath('company.name', 'Kulmiss Ltd');
        $this->getJson('/api/v1/platform/billing/settings')->assertOk()->assertJsonPath('company.tax_id', 'P051')->assertJsonPath('regions.US', 'A');
        $this->assertSame(1, PlatformAuditEntry::query()->where('action', 'billing.company_changed')->count());

        // Saving the same details again changes nothing and logs nothing.
        $this->putJson('/api/v1/platform/billing/settings', $body)->assertOk();
        $this->assertSame(1, PlatformAuditEntry::query()->where('action', 'billing.company_changed')->count());

        // An invoice keeps the details of its day.
        $this->activate($this->school, ['plan' => 'basic', 'period' => 'monthly'])->assertCreated()->assertJsonPath('total', 2900);
        $this->switchTo($this->staff('owner'))->fromApp()->putJson('/api/v1/platform/billing/settings', ['name' => 'New name'] + $body)->assertOk();
        $invoice = $this->invoice('INV-2026-0001');
        $this->assertSame('Kulmiss Ltd', $invoice->seller['name']);
        $this->assertSame(1600, $invoice->tax_rate);
        $this->assertArrayNotHasKey('tax_rate', $invoice->seller);
    }

    public function test_moving_a_country_changes_its_prices(): void
    {
        $this->switchTo($this->staff('owner'))->fromApp();

        $this->putJson('/api/v1/platform/billing/regions', ['country' => 'ke', 'region' => 'B'])->assertOk()->assertJsonPath('country', 'KE');
        $this->assertSame('B', app(PriceRegions::class)->of('KE'));
        $this->postJson("/api/v1/platform/schools/{$this->school->ulid}/billing/quote", ['plan' => 'basic', 'period' => 'monthly'])->assertJsonPath('total', 4900);

        $this->putJson('/api/v1/platform/billing/regions', ['country' => 'US', 'region' => 'C'])->assertOk();
        $this->assertArrayNotHasKey('US', app(PriceRegions::class)->stored());
        $this->assertSame('C', app(PriceRegions::class)->of('US'));

        $this->putJson('/api/v1/platform/billing/regions', ['country' => 'ZZ', 'region' => 'A'])->assertUnprocessable()->assertJsonValidationErrors('country');
        $this->putJson('/api/v1/platform/billing/regions', ['country' => 'KE', 'region' => 'D'])->assertUnprocessable()->assertJsonValidationErrors('region');
        $this->assertSame(2, PlatformAuditEntry::query()->where('action', 'billing.region_changed')->count());
    }

    public function test_plan_prices_are_edited_with_the_plan(): void
    {
        $this->switchTo($this->staff('owner'))->fromApp();

        $this->patchJson('/api/v1/platform/plans/basic', ['price_c' => 3000])->assertOk()->assertJsonPath('price_c', 3000)->assertJsonPath('price_a', 9900);
        $this->patchJson('/api/v1/platform/plans/basic', ['price_c' => 0])->assertUnprocessable();
        $this->patchJson('/api/v1/platform/plans/free', ['price_c' => 100])->assertUnprocessable();
        $this->patchJson('/api/v1/platform/plans/pro', ['pack_c' => null])->assertOk()->assertJsonPath('pack_c', null);

        $this->postJson("/api/v1/platform/schools/{$this->school->ulid}/billing/quote", ['plan' => 'basic', 'period' => 'monthly'])->assertJsonPath('total', 3000);
        $this->postJson("/api/v1/platform/schools/{$this->school->ulid}/billing/quote", ['plan' => 'pro', 'period' => 'monthly', 'packs' => 1])->assertUnprocessable();
    }
}
