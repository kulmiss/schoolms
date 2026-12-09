<?php

declare(strict_types=1);

namespace Modules\Fees\Tests;

use App\Access\Access;
use App\Access\DefaultRoles;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Fees\Tests\Concerns\FeeScenario;
use Modules\Fraud\Models\FraudAlert;
use Tests\TestCase;

/** Cashier daily closing (Phase 5 step 5, D110–D112). */
final class ClosingsTest extends TestCase
{
    use FeeScenario, RefreshDatabase;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
        $this->terms()->assertOk();
        // A cashier: may see all students and fees, and take money; nothing else.
        $this->inSchool($this->school, fn () => Role::query()->create(['key' => 'cashier', 'name' => 'Cashier', 'is_system' => false,
            'permissions' => ['students.view_all', 'fees.view', 'fees.collect'], 'field_access' => []]));
        app(Access::class)->flush();
        $this->cashier = $this->withRole($this->school, 'cashier');
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function pay(string $name, string $amount, string $method = 'cash', string $on = '2026-10-20', array $extra = []): TestResponse
    {
        return $this->postJson('/api/v1/fees/students/'.$this->students[$name].'/payments', $extra + ['amount' => $amount, 'method' => $method,
            'reference' => $method === 'cash' ? null : 'REF-'.$amount, 'paid_on' => $on]);
    }

    private function as(User $user): void
    {
        $this->switchTo($user)->fromApp();
    }

    /** Extra money the owner refuses: an approved refund to give back. Returns its id. */
    private function refundToGive(string $name, string $on): string
    {
        $this->as($this->cashier);
        $payment = (string) $this->pay($name, '45500', 'cash', $on, ['extra' => true])->assertCreated()->json('id');
        $this->as($this->owner);

        return (string) $this->postJson("/api/v1/fees/payments/$payment/advance/refuse", ['reason' => 'By mistake'])->assertOk()->json('id');
    }

    public function test_a_cashier_closes_the_day_and_then_takes_no_more_money_that_day(): void
    {
        $this->as($this->cashier);
        $this->pay('Amina', '1000')->assertCreated();
        $this->pay('Amina', '500', 'bank')->assertCreated();
        $this->pay('Amina', '200', 'mobile')->assertCreated();
        $wrong = (string) $this->pay('Brian', '300')->assertCreated()->json('id');
        $this->as($this->owner);
        $this->postJson("/api/v1/fees/payments/$wrong/void", ['reason' => 'Wrong student'])->assertOk();
        // Brian pays 500 more than owed; the owner refuses it and the cashier gives the 500 back in cash.
        $refund = $this->refundToGive('Brian', '2026-10-20');
        $this->as($this->cashier);
        $this->postJson("/api/v1/fees/refunds/$refund/paid", ['method' => 'cash', 'paid_on' => '2026-10-20'])->assertOk();

        // Cash 1,000 + 45,500 in, 500 given back: 46,000 expected. The void receipt does not count.
        $day = $this->getJson('/api/v1/fees/closing')->assertOk()->json();
        $this->assertSame(['receipts' => 4, 'cash' => '46500.00', 'bank' => '500.00', 'mobile' => '200.00', 'cash_out' => '500.00',
            'expected_cash' => '46000.00'], $day['totals']);
        $this->assertSame([false, false, false, true, false], array_column($day['receipts'], 'voided'));
        $this->assertNull($day['closing']);

        // Short by 100: a reason is needed.
        $this->postJson('/api/v1/fees/closing', ['day' => '2026-10-20', 'counted' => '45900'])->assertUnprocessable()
            ->assertJsonValidationErrors(['reason' => 'The cash is short by 100.00 KES. Write why.']);
        $this->postJson('/api/v1/fees/closing', ['day' => '2026-10-20', 'counted' => '45900', 'reason' => 'Gave change twice'])->assertCreated()
            ->assertJsonPath('difference', '-100.00')->assertJsonPath('expected_cash', '46000.00')->assertJsonPath('counted_cash', '45900.00');
        $this->postJson('/api/v1/fees/closing', ['day' => '2026-10-20', 'counted' => '46000'])->assertUnprocessable()->assertJsonValidationErrors('day');

        // The day is locked for this cashier: no payment, no cash given back.
        $this->pay('Amina', '10')->assertUnprocessable()->assertJsonValidationErrors(['paid_on' => 'You closed this day. Ask the accountant to reopen it.']);
        $this->pay('Amina', '10', 'cash', '2026-10-19')->assertCreated();
        $second = $this->refundToGive('Amina', '2026-10-19');
        $this->as($this->cashier);
        $this->postJson("/api/v1/fees/refunds/$second/paid", ['method' => 'cash', 'paid_on' => '2026-10-20'])->assertUnprocessable()
            ->assertJsonValidationErrors('paid_on');
        // Bank money is not in the drawer, so it may still go out.
        $this->postJson("/api/v1/fees/refunds/$second/paid", ['method' => 'bank', 'reference' => 'B1', 'paid_on' => '2026-10-20'])->assertOk();

        // Other people still take money that day.
        $this->as($this->owner);
        $this->pay('Brian', '5', 'cash', '2026-10-20', ['extra' => true])->assertCreated();
        $this->assertBooksAddUp();
    }

    public function test_the_accountant_or_owner_reopens_a_day_and_sees_every_cashier(): void
    {
        $this->as($this->cashier);
        $this->pay('Amina', '1000')->assertCreated();
        $this->pay('Amina', '400', 'cash', '2026-10-18')->assertCreated();
        $closing = (string) $this->postJson('/api/v1/fees/closing', ['day' => '2026-10-20', 'counted' => '1000'])->assertCreated()
            ->assertJsonPath('difference', '0.00')->assertJsonPath('reason', null)->json('id');
        $this->as($this->owner);
        $this->pay('Brian', '700')->assertCreated();

        // The cashier sees only their own closings; nobody but the accountant and owner may reopen.
        $this->as($this->cashier);
        $list = $this->getJson('/api/v1/fees/closings?from=2026-10-01&to=2026-10-20')->assertOk()->json();
        $this->assertFalse($list['all']);
        $this->assertSame([$closing], array_column($list['closings'], 'id'));
        $this->assertSame([['cashier' => $this->cashier->name, 'day' => '2026-10-18', 'receipts' => 1]], $list['not_closed']);
        $this->postJson("/api/v1/fees/closings/$closing/reopen", ['reason' => 'Late payment'])->assertForbidden();
        $this->as($this->withRole($this->school, DefaultRoles::PRINCIPAL));
        $this->postJson("/api/v1/fees/closings/$closing/reopen", ['reason' => 'Late payment'])->assertForbidden();
        $this->assertSame([], $this->getJson('/api/v1/fees/closings?from=2026-10-01&to=2026-10-20')->json('closings'));

        // The accountant sees every cashier, the days nobody closed, and totals per cashier.
        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->as($accountant);
        $list = $this->getJson('/api/v1/fees/closings?from=2026-10-01&to=2026-10-20')->assertOk()->json();
        $this->assertTrue($list['all']);
        $this->assertEqualsCanonicalizing([['cashier' => $this->owner->name, 'day' => '2026-10-20', 'receipts' => 1],
            ['cashier' => $this->cashier->name, 'day' => '2026-10-18', 'receipts' => 1]], $list['not_closed']);
        $this->assertSame([['cashier' => $this->cashier->name, 'days' => 1, 'expected_cash' => '1000.00', 'counted_cash' => '1000.00',
            'difference' => '0.00', 'bank' => '0.00', 'mobile' => '0.00']], $list['per_cashier']);
        $this->assertFalse($list['closings'][0]['changed_since']);

        // A receipt voided after closing: the closing shows that its day changed.
        $receipt = $this->getJson('/api/v1/fees/students/'.$this->students['Amina'])->json('payments.0.id');
        $this->assertSame([], $this->inSchool($this->school, fn (): array => FraudAlert::query()->pluck('kind')->all()), 'Voids before: none after closing.');
        $this->postJson("/api/v1/fees/payments/$receipt/void", ['reason' => 'Typo'])->assertOk();
        $this->assertTrue($this->getJson('/api/v1/fees/closings?from=2026-10-20&to=2026-10-20')->json('closings.0.changed_since'));
        // Fraud check (D163): the owner hears of a void after the day was closed.
        $this->assertSame([['void_after_closing', $accountant->name]], $this->inSchool($this->school,
            fn (): array => FraudAlert::query()->get()->map(fn (FraudAlert $a): array => [$a->kind, $a->user_name])->all()));

        $this->postJson("/api/v1/fees/closings/$closing/reopen", [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/fees/closings/$closing/reopen", ['reason' => 'Late payment'])->assertOk()
            ->assertJsonPath('reopened.reason', 'Late payment')->assertJsonPath('reopened.by', $accountant->name);
        $this->postJson("/api/v1/fees/closings/$closing/reopen", ['reason' => 'Again'])->assertUnprocessable();

        // Open again: the cashier takes money and closes a second time; the first closing stays, marked reopened.
        $this->as($this->cashier);
        $this->pay('Amina', '50')->assertCreated();
        $this->postJson('/api/v1/fees/closing', ['day' => '2026-10-20', 'counted' => '50'])->assertCreated()->assertJsonPath('expected_cash', '50.00');
        $closings = $this->getJson('/api/v1/fees/closings?from=2026-10-20&to=2026-10-20')->json('closings');
        // Oldest first within a day: the reopened one, then the new one.
        $this->assertSame([true, false], array_map(fn (array $c): bool => $c['reopened'] !== null, $closings));
        $this->assertSame(['1000.00', '50.00'], array_column($closings, 'counted_cash'));
    }

    public function test_closing_dates_and_counts_are_checked(): void
    {
        $this->as($this->cashier);
        $close = fn (string $day, string $counted): TestResponse => $this->postJson('/api/v1/fees/closing', ['day' => $day, 'counted' => $counted]);
        $close('2026-10-21', '0')->assertUnprocessable()->assertJsonValidationErrors('day');
        $close('2026-09-18', '0')->assertUnprocessable()->assertJsonValidationErrors('day');
        $close('2026-10-20', 'abc')->assertUnprocessable()->assertJsonValidationErrors('counted');
        $close('2026-10-20', '-5')->assertUnprocessable()->assertJsonValidationErrors('counted');
        $this->getJson('/api/v1/fees/closing?day=2026-10-21')->assertUnprocessable();
        $this->getJson('/api/v1/fees/closings?from=2026-01-01&to=2026-10-20')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->getJson('/api/v1/fees/closings?from=2026-10-20&to=2026-10-19')->assertUnprocessable()->assertJsonValidationErrors('to');
        // No dates: this month so far.
        $this->getJson('/api/v1/fees/closings')->assertOk()->assertJsonPath('from', '2026-10-01')->assertJsonPath('to', '2026-10-20');

        // Nothing taken, nothing counted: closes at 0 with no reason.
        $close('2026-09-19', '0')->assertCreated()->assertJsonPath('receipts', 0)->assertJsonPath('difference', '0.00');
        // Over by 0.50 also needs a reason.
        $close('2026-10-20', '0.50')->assertUnprocessable()->assertJsonValidationErrors(['reason' => 'The cash is over by 0.50 KES. Write why.']);

        // Only people who take money have a day to close.
        $this->as($this->withRole($this->school, DefaultRoles::PRINCIPAL));
        $this->getJson('/api/v1/fees/closing')->assertForbidden();
    }
}
