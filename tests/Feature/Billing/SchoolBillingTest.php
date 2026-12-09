<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use App\Access\DefaultRoles;
use App\Billing\Billing;
use App\Billing\BillingPdf;
use App\Billing\Mail\BillingMail;
use App\Billing\Mail\PlatformAlertMail;
use App\Billing\Mail\SendBillingMail;
use App\Billing\TellPlatform;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\UpgradeRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Modules\Students\Models\Student;
use RuntimeException;
use Tests\TestCase;

final class SchoolBillingTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['name' => 'Hillside', 'code' => 'HILL', 'plan_id' => Plan::query()->where('key', 'free')->value('id')]);
        $this->inSchool($this->school, fn () => Branch::factory()->create(['is_main' => true, 'code' => 'MAIN']));
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER, User::factory()->create(['name' => 'Amina Otieno', 'email' => 'amina@hillside.test']));
    }

    private function billingStaff(): User
    {
        return User::factory()->create(['platform_role' => 'billing', 'email' => 'billing@schoolms.test', 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
    }

    private function activate(string $plan = 'pro', string $period = 'monthly', int $packs = 0): PlatformInvoice
    {
        Queue::fake();

        return app(Billing::class)->activate($this->school, Plan::query()->where('key', $plan)->firstOrFail(), $period, $packs, null, 'Test');
    }

    public function test_only_the_owner_sees_the_plan_page(): void
    {
        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);

        $this->actingAs($principal)->fromApp()->getJson('/api/v1/billing')->assertForbidden();
        $this->postJson('/api/v1/billing/upgrade-requests', ['plan' => 'pro', 'period' => 'monthly'])->assertForbidden();
        $this->switchTo($this->owner)->fromApp()->getJson('/api/v1/billing')->assertOk();
    }

    public function test_the_plan_page_shows_the_plan_use_prices_and_invoices(): void
    {
        $invoice = $this->activate('pro', 'term', 1);
        $this->inSchool($this->school, fn () => Student::factory()->count(3)->create());

        $this->actingAs($this->owner)->fromApp()->getJson('/api/v1/billing')
            ->assertOk()
            ->assertJsonPath('plan.key', 'pro')
            ->assertJsonPath('period', 'term')
            ->assertJsonPath('packs', 1)
            ->assertJsonPath('ends_on', '2027-04-09')
            ->assertJsonPath('grace_ends_on', '2027-04-16')
            ->assertJsonPath('days_left', 120)
            ->assertJsonPath('read_only', false)
            ->assertJsonPath('demo', false)
            ->assertJsonPath('usage.0', ['key' => 'branches', 'used' => 1, 'limit' => 3])
            ->assertJsonPath('usage.1', ['key' => 'staff', 'used' => 1, 'limit' => null])
            ->assertJsonPath('usage.2.key', 'storage_mb')
            ->assertJsonPath('usage.3', ['key' => 'students', 'used' => 3, 'limit' => 1500])
            ->assertJsonCount(2, 'prices')
            ->assertJsonPath('prices.0.key', 'basic')
            ->assertJsonPath('prices.0.prices', ['monthly' => 2500, 'term' => 9500, 'yearly' => 25000])
            ->assertJsonPath('prices.0.pack', null)
            ->assertJsonPath('prices.1.pack.yearly', 25000)
            ->assertJsonPath('invoices.0.number', $invoice->number)
            ->assertJsonPath('invoices.0.total', 26220 + 9500)
            ->assertJsonPath('request', null);
    }

    public function test_the_owner_downloads_only_own_invoices_and_receipts(): void
    {
        $invoice = $this->activate();
        $other = $this->makeSchool();
        $foreign = $this->context()->runAs($other, fn (): PlatformInvoice => PlatformInvoice::factory()->create());

        $this->actingAs($this->owner)->fromApp();
        $response = $this->get("/api/v1/billing/invoices/{$invoice->ulid}/pdf")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="INV-2026-0001.pdf"');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $this->get("/api/v1/billing/invoices/{$invoice->ulid}/pdf?kind=receipt")->assertNotFound();
        $this->get("/api/v1/billing/invoices/{$foreign->ulid}/pdf")->assertNotFound();

        app(Billing::class)->markPaid($invoice, CarbonImmutable::parse('2026-12-10'), 'bank', null);
        $this->get("/api/v1/billing/invoices/{$invoice->ulid}/pdf?kind=receipt")->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="RCT-2026-0001.pdf"');
        $this->get("/api/v1/billing/invoices/{$invoice->ulid}/pdf?kind=other")->assertUnprocessable();
    }

    public function test_the_pdf_content(): void
    {
        $invoice = $this->activate('pro', 'monthly', 2);
        $pdf = app(BillingPdf::class);

        $content = $pdf->content($invoice, BillingPdf::INVOICE);
        $this->assertSame('INVOICE', $content['title']);
        $this->assertSame('INV-2026-0001', $content['number']);
        $this->assertSame('10 Dec 2026 – 9 Jan 2027', $content['period']);
        $this->assertSame([['Pro plan, monthly', '1', '69.00 USD', '69.00 USD'], ['Extra 500 students', '2', '25.00 USD', '50.00 USD']], $content['lines']);
        $this->assertSame('119.00 USD', $content['total']);
        $this->assertNull($content['tax_label']);
        $this->assertNull($content['paid']);
        $this->assertSame(['name' => 'Hillside', 'code' => 'HILL', 'contact' => 'Amina Otieno', 'email' => 'amina@hillside.test', 'country' => 'KE'], $content['buyer']);

        $paid = app(Billing::class)->markPaid($invoice, CarbonImmutable::parse('2026-12-11'), 'mobile', 'QX81');
        $receipt = $pdf->content($paid, BillingPdf::RECEIPT);
        $this->assertSame('RECEIPT', $receipt['title']);
        $this->assertSame('RCT-2026-0001', $receipt['number']);
        $this->assertSame('11 Dec 2026', $receipt['issued']);
        $this->assertSame(['receipt' => 'RCT-2026-0001', 'on' => '11 Dec 2026', 'method' => 'Mobile money', 'reference' => 'QX81'], $receipt['paid']);

        $html = view('billing.invoice', ['d' => $receipt])->render();
        $this->assertStringContainsString('Total paid', $html);
        $this->assertStringContainsString('INV-2026-0001', $html);

        $this->expectException(\LogicException::class);
        $pdf->content($this->activate('basic'), BillingPdf::RECEIPT);
    }

    public function test_the_invoice_and_receipt_are_emailed_with_the_pdf(): void
    {
        config(['schoolms.notifications.fake' => false]);
        Mail::fake();
        $invoice = $this->activate();

        (new SendBillingMail($invoice->id, SendBillingMail::INVOICE))->handle($this->context(), app(BillingPdf::class));

        Mail::assertSent(BillingMail::class, function (BillingMail $mail): bool {
            $attachments = $mail->attachments();

            return $mail->hasTo('amina@hillside.test') && $mail->subjectLine === 'Invoice INV-2026-0001 from SchoolMS'
                && str_contains($mail->body, 'Amount due: 69.00 USD by 10 Dec 2026')
                && count($attachments) === 1 && $attachments[0]->as === 'INV-2026-0001.pdf';
        });

        app(Billing::class)->markPaid($invoice, CarbonImmutable::parse('2026-12-10'), 'bank', null);
        (new SendBillingMail($invoice->id, SendBillingMail::RECEIPT))->handle($this->context(), app(BillingPdf::class));
        Mail::assertSent(BillingMail::class, fn (BillingMail $m): bool => $m->subjectLine === 'Receipt RCT-2026-0001 from SchoolMS');

        // An invoice paid or voided before its email went out is not sent any more.
        (new SendBillingMail($invoice->id, SendBillingMail::INVOICE))->handle($this->context(), app(BillingPdf::class));
        Mail::assertSent(BillingMail::class, 2);
    }

    public function test_billing_emails_respect_local_fake_mode(): void
    {
        Mail::fake();
        $invoice = $this->activate();

        (new SendBillingMail($invoice->id, SendBillingMail::INVOICE))->handle($this->context(), app(BillingPdf::class));

        Mail::assertNothingSent();
    }

    public function test_activation_queues_the_email_only_after_the_save(): void
    {
        Queue::fake();
        app(Billing::class)->activate($this->school, Plan::query()->where('key', 'basic')->firstOrFail(), 'monthly', 0, null, 'Test');

        Queue::assertPushed(SendBillingMail::class, 1);
    }

    public function test_an_upgrade_request_reaches_super_admin(): void
    {
        Queue::fake();
        $this->actingAs($this->owner)->fromApp();

        $this->postJson('/api/v1/billing/upgrade-requests', ['plan' => 'free', 'period' => 'monthly'])->assertUnprocessable();
        $this->postJson('/api/v1/billing/upgrade-requests', ['plan' => 'basic', 'period' => 'monthly', 'packs' => 1])->assertUnprocessable();
        $this->postJson('/api/v1/billing/upgrade-requests', ['plan' => 'pro', 'period' => 'daily'])->assertUnprocessable()->assertJsonValidationErrors('period');

        $id = $this->postJson('/api/v1/billing/upgrade-requests', ['plan' => 'pro', 'period' => 'yearly', 'packs' => 2, 'message' => '  Please call me.  '])
            ->assertCreated()->json('id');
        $this->postJson('/api/v1/billing/upgrade-requests', ['plan' => 'basic', 'period' => 'monthly'])->assertStatus(409);

        $row = $this->inSchool($this->school, fn (): UpgradeRequest => UpgradeRequest::query()->where('ulid', $id)->firstOrFail());
        $this->assertSame([2, 'Please call me.', 'yearly', $this->owner->id], [$row->packs, $row->message, $row->period, $row->user_id]);

        Queue::assertPushed(TellPlatform::class, fn (TellPlatform $job): bool => $job->channel === TellPlatform::EMAIL
            && $job->subject === 'Upgrade request: Hillside'
            && str_contains($job->text, 'asks for Pro, yearly, +2 extra 500-student packs.')
            && str_contains($job->text, 'From: Amina Otieno <amina@hillside.test>')
            && str_contains($job->text, 'Please call me.'));
        // Telegram is not set up here.
        Queue::assertPushed(TellPlatform::class, 1);

        $this->getJson('/api/v1/billing')->assertJsonPath('request.plan', 'Pro')->assertJsonPath('request.packs', 2);

        // Super Admin answers it; then the school may ask again.
        $staff = $this->billingStaff();
        $this->switchTo($staff)->fromApp()->getJson('/api/v1/platform/billing/requests?status=open')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.school.name', 'Hillside')->assertJsonPath('data.0.by.email', 'amina@hillside.test');
        $this->postJson("/api/v1/platform/billing/requests/$id", ['status' => 'done'])->assertOk();
        $this->postJson("/api/v1/platform/billing/requests/$id", ['status' => 'declined'])->assertStatus(409);
        $this->postJson("/api/v1/platform/billing/requests/$id", ['status' => 'open'])->assertUnprocessable();
        $this->getJson('/api/v1/platform/billing/requests?status=open')->assertJsonCount(0, 'data');
        $this->assertSame($staff->id, $this->inSchool($this->school, fn () => UpgradeRequest::query()->sole()->handled_by));

        $this->switchTo($this->owner)->fromApp()->postJson('/api/v1/billing/upgrade-requests', ['plan' => 'basic', 'period' => 'monthly'])->assertCreated();
    }

    public function test_the_demo_school_cannot_ask_for_an_upgrade(): void
    {
        $this->school->forceFill(['is_demo' => true])->save();

        $this->actingAs($this->owner)->fromApp()->postJson('/api/v1/billing/upgrade-requests', ['plan' => 'pro', 'period' => 'monthly'])->assertUnprocessable();
        $this->getJson('/api/v1/billing')->assertOk()->assertJsonPath('demo', true);
    }

    public function test_platform_alerts_go_by_email_and_telegram(): void
    {
        config(['schoolms.notifications.fake' => false, 'schoolms.platform_alerts.telegram_bot_token' => '123:secret', 'schoolms.platform_alerts.telegram_chat_id' => '-100200']);
        Mail::fake();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->billingStaff();
        User::factory()->create(['platform_role' => 'support', 'email' => 'support@schoolms.test']);

        TellPlatform::send('Upgrade request: Hillside', 'Details');

        // The platform owner and billing helpers, not support.
        Mail::assertSent(PlatformAlertMail::class, fn (PlatformAlertMail $m): bool => $m->hasTo('billing@schoolms.test') && $m->subjectLine === 'Upgrade request: Hillside');
        Mail::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $r): bool => $r->url() === 'https://api.telegram.org/bot123:secret/sendMessage'
            && $r['chat_id'] === '-100200' && $r['text'] === "Upgrade request: Hillside\n\nDetails");
        Http::assertSentCount(1);
    }

    public function test_a_telegram_failure_never_shows_the_bot_token(): void
    {
        config(['schoolms.notifications.fake' => false, 'schoolms.platform_alerts.telegram_bot_token' => '123:secret', 'schoolms.platform_alerts.telegram_chat_id' => '-100200']);
        Http::fake(fn () => throw new ConnectionException('cURL error 6 for https://api.telegram.org/bot123:secret/sendMessage'));

        try {
            (new TellPlatform(TellPlatform::TELEGRAM, 'S', 'T'))->handle();
            $this->fail('A failure must be reported so the job tries again.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('secret', $e->getMessage());
        }
    }

    public function test_a_refused_telegram_message_is_reported(): void
    {
        config(['schoolms.notifications.fake' => false, 'schoolms.platform_alerts.telegram_bot_token' => '123:secret', 'schoolms.platform_alerts.telegram_chat_id' => '-100200']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 401)]);

        try {
            (new TellPlatform(TellPlatform::TELEGRAM, 'S', 'T'))->handle();
            $this->fail('A refused message must be reported.');
        } catch (RuntimeException $e) {
            $this->assertSame('Telegram refused the message (HTTP 401).', $e->getMessage());
        }
    }

    public function test_the_owner_sees_the_plan_end_in_the_app(): void
    {
        $this->activate('basic');
        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);

        $this->actingAs($this->owner)->fromApp()->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('billing', ['ends_on' => '2027-01-09', 'days_left' => 30, 'grace_days' => 7, 'read_only' => false]);
        $this->switchTo($teacher)->fromApp()->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('billing', null);

        $this->school->forceFill(['plan_ends_on' => null])->save();
        $this->switchTo($this->owner)->fromApp()->getJson('/api/v1/auth/me')->assertJsonPath('billing', null);

        $this->school->forceFill(['status' => School::STATUS_READ_ONLY, 'billing_lapsed_at' => now(), 'plan_ends_on' => '2026-11-30'])->save();
        $this->switchTo($this->owner)->fromApp()->getJson('/api/v1/auth/me')
            ->assertJsonPath('billing', ['ends_on' => '2026-11-30', 'days_left' => -10, 'grace_days' => 7, 'read_only' => true]);
    }

    public function test_the_platform_school_page_shows_its_billing(): void
    {
        $this->activate('pro', 'monthly', 1);

        $this->actingAs($this->billingStaff())->fromApp()->getJson("/api/v1/platform/schools/{$this->school->ulid}/billing")->assertOk()
            ->assertJsonPath('region', 'C')
            ->assertJsonPath('period', 'monthly')
            ->assertJsonPath('packs', 1)
            ->assertJsonPath('ends_on', '2027-01-09')
            ->assertJsonPath('grace_ends_on', '2027-01-16')
            ->assertJsonPath('lapsed', false)
            ->assertJsonPath('invoices.0.number', 'INV-2026-0001');
    }
}
