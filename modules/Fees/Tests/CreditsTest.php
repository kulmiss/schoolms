<?php

declare(strict_types=1);

namespace Modules\Fees\Tests;

use App\Access\Access;
use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Fees\FeeLock;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Modules\Fees\FeesFeeLock;
use Modules\Fees\Models\CreditEntry;
use Modules\Fees\Tests\Concerns\FeeScenario;
use Modules\Students\Models\Student;
use Tests\TestCase;

/** Extra money, credit, refunds, old balances and the fee lock (Phase 5 step 4, D108). */
final class CreditsTest extends TestCase
{
    use FeeScenario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
        // Term 1 15,000.00 (due 2026-09-05, overdue), Term 2 15,000.50, Term 3 14,999.50: 45,000.00 each.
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

    /** Pays the whole year (45,000.00) plus 1,000.00 extra, and the owner keeps the extra as credit. Returns the payment id. */
    private function creditOf(string $name): string
    {
        $id = (string) $this->pay($name, '46000', ['extra' => true])->assertCreated()->json('id');
        $this->postJson("/api/v1/fees/payments/$id/advance/approve")->assertOk();

        return $id;
    }

    private function addCharge(string $name, string $amount, string $description = 'Trip'): TestResponse
    {
        return $this->postJson('/api/v1/fees/students/'.$this->students[$name].'/charges', ['year' => $this->year, 'type' => $this->tuition,
            'description' => $description, 'amount' => $amount, 'due_on' => '2026-11-01']);
    }

    /**
     * @return array<string, mixed>
     */
    private function book(string $name): array
    {
        return (array) $this->getJson('/api/v1/fees/students/'.$this->students[$name])->assertOk()->json();
    }

    public function test_extra_money_waits_for_the_owner_then_pays_new_fees_by_itself(): void
    {
        // Without the cashier saying yes, more than is owed is refused (as before).
        $this->pay('Amina', '46000')->assertUnprocessable();

        $payment = $this->pay('Amina', '46000', ['extra' => true])->assertCreated()
            ->assertJsonPath('advance', '1000.00')->assertJsonPath('advance_status', 'waiting')->assertJsonPath('balance_after', '0.00')->json('id');
        $this->assertSame('0.00', $this->book('Amina')['credit']['balance'], 'Not credit until the owner says yes.');
        $this->assertSame([$payment], array_column($this->getJson('/api/v1/fees/waiting')->assertOk()->json('advances'), 'id'));

        // Only the owner decides: not the principal, not the accountant.
        foreach ([DefaultRoles::PRINCIPAL, DefaultRoles::ACCOUNTANT] as $role) {
            $this->switchTo($this->withRole($this->school, $role))->fromApp()->postJson("/api/v1/fees/payments/$payment/advance/approve")->assertForbidden();
        }

        // Even a role given the right is refused: the owner is checked inside too.
        $this->inSchool($this->school, function (): void {
            $role = Role::query()->where('key', DefaultRoles::PRINCIPAL)->firstOrFail();
            $role->update(['permissions' => [...$role->permissions, 'fees.approve_money']]);
        });
        app(Access::class)->flush();
        $principal = $this->withRole($this->school, DefaultRoles::PRINCIPAL);
        $this->switchTo($principal)->fromApp()->postJson("/api/v1/fees/payments/$payment/advance/approve")
            ->assertForbidden()->assertJsonPath('message', 'Only the owner decides on extra money and refunds.');

        $this->switchTo($this->owner)->fromApp()->postJson("/api/v1/fees/payments/$payment/advance/approve")->assertOk();
        $this->postJson("/api/v1/fees/payments/$payment/advance/approve")->assertUnprocessable();
        $this->assertSame('1000.00', $this->book('Amina')['credit']['balance']);
        $this->assertSame([], $this->getJson('/api/v1/fees/waiting')->json('advances'));

        // A new fee is paid from the credit at once.
        $this->addCharge('Amina', '600')->assertOk();
        $book = $this->book('Amina');
        $this->assertSame('400.00', $book['credit']['balance']);
        $this->assertSame('0.00', $book['totals']['balance']);
        $this->assertBooksAddUp();
    }

    public function test_a_payment_split_by_hand_may_carry_extra_money_only_after_everything_owed(): void
    {
        $charges = $this->account('Amina');
        $split = fn (string $t1, string $t2, string $t3): array => [['charge' => $charges['Tuition · Term 1']['id'], 'amount' => $t1],
            ['charge' => $charges['Tuition · Term 2']['id'], 'amount' => $t2], ['charge' => $charges['Tuition · Term 3']['id'], 'amount' => $t3]];

        $this->pay('Amina', '45500', ['extra' => true, 'split' => $split('15000', '15000', '14999.50')])->assertUnprocessable();
        $this->pay('Amina', '45500', ['extra' => true, 'split' => $split('15000', '15000.50', '14999.50')])->assertCreated()
            ->assertJsonPath('advance', '500.00');
        $this->assertBooksAddUp();
    }

    public function test_refused_extra_money_is_given_back_by_the_cashier(): void
    {
        $payment = (string) $this->pay('Amina', '45500', ['extra' => true])->assertCreated()->json('id');
        $refund = $this->postJson("/api/v1/fees/payments/$payment/advance/refuse", ['reason' => 'Paid by mistake'])->assertOk()
            ->assertJsonPath('kind', 'advance')->assertJsonPath('status', 'approved')->assertJsonPath('amount', '500.00')->json('id');
        $this->assertSame('0.00', $this->book('Amina')['credit']['balance']);
        $this->assertSame([$refund], array_column($this->getJson('/api/v1/fees/waiting')->json('refunds'), 'id'));

        // The receipt cannot be voided while its extra money is being given back.
        $this->postJson("/api/v1/fees/payments/$payment/void", ['reason' => 'Typo'])->assertUnprocessable();

        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->switchTo($accountant)->fromApp();
        $this->postJson("/api/v1/fees/refunds/$refund/paid", ['method' => 'bank', 'paid_on' => '2026-10-20'])->assertUnprocessable()->assertJsonValidationErrors('reference');
        $this->postJson("/api/v1/fees/refunds/$refund/paid", ['method' => 'cash', 'paid_on' => '2026-10-21'])->assertUnprocessable()->assertJsonValidationErrors('paid_on');
        $this->assertSame([], $this->moneyDays('2026-10-19', '2026-10-19'), 'Nothing on the 19th yet (the day is now kept).');
        $this->postJson("/api/v1/fees/refunds/$refund/paid", ['method' => 'mobile', 'reference' => 'QX12', 'paid_on' => '2026-10-19'])->assertOk()
            ->assertJsonPath('status', 'paid');
        // Dashboards: money given back on the day it went out.
        $this->assertSame(['given_back' => 50000], $this->moneyDays('2026-10-19', '2026-10-19')['2026-10-19']);
        $this->postJson("/api/v1/fees/refunds/$refund/paid", ['method' => 'cash', 'paid_on' => '2026-10-20'])->assertUnprocessable();
        $this->assertSame([], $this->getJson('/api/v1/fees/waiting')->json('refunds'));
        $this->assertBooksAddUp();
    }

    public function test_credit_asked_back_is_kept_aside_until_the_owner_decides(): void
    {
        $this->creditOf('Amina');

        // The accountant asks; never more than the credit.
        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->switchTo($accountant)->fromApp();
        $url = '/api/v1/fees/students/'.$this->students['Amina'].'/refunds';
        $this->postJson($url, ['amount' => '1000.01', 'reason' => 'Leaving'])->assertUnprocessable()->assertJsonValidationErrors('amount');
        $refund = $this->postJson($url, ['amount' => '600', 'reason' => 'Leaving'])->assertCreated()->assertJsonPath('status', 'waiting')->json('id');
        $this->postJson($url, ['amount' => '400.01', 'reason' => 'Twice'])->assertUnprocessable();
        $this->postJson("/api/v1/fees/refunds/$refund/decide", ['approve' => true])->assertForbidden();
        $this->postJson("/api/v1/fees/refunds/$refund/paid", ['method' => 'cash', 'paid_on' => '2026-10-20'])->assertUnprocessable();

        // The 600 kept aside does not pay new fees.
        $this->switchTo($this->owner)->fromApp();
        $this->addCharge('Amina', '700')->assertOk();
        $book = $this->book('Amina');
        $this->assertSame(['600.00', '600.00', '300.00'], [$book['credit']['balance'], $book['credit']['reserved'], $book['totals']['balance']]);

        // Refused: the credit pays the fee after all.
        $this->postJson("/api/v1/fees/refunds/$refund/decide", ['approve' => false])->assertOk()->assertJsonPath('status', 'refused');
        $book = $this->book('Amina');
        $this->assertSame(['300.00', '0.00', '0.00'], [$book['credit']['balance'], $book['credit']['reserved'], $book['totals']['balance']]);

        // Approved: taken from the credit at once.
        $this->switchTo($accountant)->fromApp();
        $second = $this->postJson($url, ['amount' => '300', 'reason' => 'Leaving'])->assertCreated()->json('id');
        $this->switchTo($this->owner)->fromApp();
        $this->postJson("/api/v1/fees/refunds/$second/decide", ['approve' => true])->assertOk()->assertJsonPath('status', 'approved');
        $this->postJson("/api/v1/fees/refunds/$second/decide", ['approve' => false])->assertUnprocessable();
        $this->assertSame('0.00', $this->book('Amina')['credit']['balance']);
        $this->assertBooksAddUp();
    }

    public function test_voiding_a_receipt_takes_its_credit_back_only_while_unused(): void
    {
        $payment = $this->creditOf('Amina');
        $this->postJson("/api/v1/fees/payments/$payment/void", ['reason' => 'Wrong student'])->assertOk();
        $book = $this->book('Amina');
        $this->assertSame(['0.00', '45000.00'], [$book['credit']['balance'], $book['totals']['balance']]);
        $this->assertBooksAddUp();

        $second = $this->creditOf('Brian');
        $this->addCharge('Brian', '250')->assertOk();
        $this->postJson("/api/v1/fees/payments/$second/void", ['reason' => 'Wrong student'])->assertUnprocessable();
        $this->assertSame('750.00', $this->book('Brian')['credit']['balance']);
        $this->assertBooksAddUp();
    }

    public function test_a_fee_paid_from_credit_can_be_cancelled_and_the_credit_comes_back(): void
    {
        $this->creditOf('Amina');
        $this->addCharge('Amina', '600')->assertOk();
        $trip = $this->account('Amina')['Trip']['id'];

        $this->postJson("/api/v1/fees/charges/$trip/cancel", ['reason' => 'Trip off'])->assertOk();
        $this->assertSame('1000.00', $this->book('Amina')['credit']['balance']);
        $this->assertBooksAddUp();
        $this->assertSame(['used', 'returned'], $this->inSchool($this->school, fn () => CreditEntry::query()
            ->whereNotNull('student_charge_id')->orderBy('id')->pluck('kind')->all()));
    }

    public function test_the_fee_lock_is_off_until_the_school_turns_it_on(): void
    {
        $this->assertInstanceOf(FeesFeeLock::class, app(FeeLock::class));
        $amina = $this->inSchool($this->school, fn () => Student::query()->where('ulid', $this->students['Amina'])->value('id'));
        $locked = fn (): bool => app(FeeLock::class)->isLocked($this->school, (int) $amina);

        // Term 1 (15,000.00) is overdue, but the lock is off at first (D97).
        $this->getJson('/api/v1/fees/lock')->assertOk()->assertExactJson(['on' => false, 'minimum' => '0.00']);
        $this->assertFalse($locked());

        $this->putJson('/api/v1/fees/lock', ['on' => true, 'minimum' => '15000'])->assertOk()->assertExactJson(['on' => true, 'minimum' => '15000.00']);
        $this->assertFalse($locked(), 'Only above the minimum.');
        $this->putJson('/api/v1/fees/lock', ['on' => true, 'minimum' => '14999.99'])->assertOk();
        $this->assertTrue($locked());
        $this->assertTrue($this->book('Amina')['locked']);
        $this->assertSame([(int) $amina => true], app(FeeLock::class)->lockedMany($this->school, [(int) $amina]));

        // Fees not yet due never lock; paying a little brings it under the minimum.
        $this->pay('Amina', '0.02')->assertCreated();
        $this->assertFalse($locked());
        $this->putJson('/api/v1/fees/lock', ['on' => true, 'minimum' => '-1'])->assertUnprocessable();

        // Fees module OFF for the school: nobody is locked.
        $this->putJson('/api/v1/fees/lock', ['on' => true, 'minimum' => '0'])->assertOk();
        $this->assertTrue($locked());
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'fees', false);
        $this->assertFalse($locked());
    }

    public function test_only_the_owner_turns_the_fee_lock_on_or_off(): void
    {
        // Hiding results is a big decision: not the principal, not the accountant (owner's answer, D109).
        foreach ([DefaultRoles::PRINCIPAL, DefaultRoles::ACCOUNTANT] as $role) {
            $this->switchTo($this->withRole($this->school, $role))->fromApp();
            $this->getJson('/api/v1/fees/lock')->assertOk();
            $this->putJson('/api/v1/fees/lock', ['on' => true, 'minimum' => '0'])->assertForbidden();
        }

        // Even a role given the right is refused: the owner is checked inside too.
        $this->inSchool($this->school, function (): void {
            $role = Role::query()->where('key', DefaultRoles::PRINCIPAL)->firstOrFail();
            $role->update(['permissions' => [...$role->permissions, 'fees.lock']]);
        });
        app(Access::class)->flush();
        $this->switchTo($this->withRole($this->school, DefaultRoles::PRINCIPAL))->fromApp();
        $this->putJson('/api/v1/fees/lock', ['on' => true, 'minimum' => '0'])->assertForbidden()
            ->assertJsonPath('message', 'Only the owner turns the fee lock on or off.');

        $this->switchTo($this->owner)->fromApp();
        $this->getJson('/api/v1/fees/lock')->assertExactJson(['on' => false, 'minimum' => '0.00']);
        $this->putJson('/api/v1/fees/lock', ['on' => true, 'minimum' => '0'])->assertOk();
    }

    public function test_only_the_owner_imports_old_balances_and_never_twice(): void
    {
        $number = fn (string $name): string => (string) $this->book($name)['student']['number'];
        $file = function (array $lines): UploadedFile {
            $path = (string) tempnam(sys_get_temp_dir(), 'csv');
            $handle = fopen($path, 'w');
            $this->assertNotFalse($handle);
            foreach ($lines as $line) {
                fputcsv($handle, $line, ',', '"', '');
            }
            fclose($handle);

            return new UploadedFile($path, 'balances.csv', null, null, true);
        };
        $lines = [['student_no', 'owed', 'credit', 'due_on'], [$number('Amina'), '2500', '', '2026-09-30'], [$number('Brian'), '', '50000', ''],
            ['NOPE-1', '10', '', ''], [$number('Amina'), '1', '1', ''], [$number('Brian'), '', '0', '']];

        // The principal does not even see it.
        $this->switchTo($this->withRole($this->school, DefaultRoles::PRINCIPAL))->fromApp();
        $this->assertNotContains('opening_balances', array_column($this->getJson('/api/v1/imports')->json('data'), 'key'));
        $this->switchTo($this->owner)->fromApp();

        $preview = $this->post('/api/v1/imports/opening_balances', ['file' => $file($lines)], ['Accept' => 'application/json'])->assertCreated()->json();
        $this->assertSame(['rows' => 5, 'ready' => 2, 'errors' => 3, 'duplicates' => 0], $preview['totals']);
        $this->assertSame(['student_no'], array_keys($preview['rows'][2]['errors']));
        $this->assertSame(['credit'], array_keys($preview['rows'][3]['errors']));
        $this->assertSame(['credit'], array_keys($preview['rows'][4]['errors']));
        $this->postJson("/api/v1/import-batches/{$preview['id']}/run")->assertOk()->assertJsonPath('imported', 2);

        // Amina owes 2,500.00 more, overdue since 30 September; Brian's credit paid his whole year.
        $amina = $this->account('Amina')['Old balance'];
        $this->assertSame(['2500.00', '2026-09-30', true], [$amina['amount'], $amina['due_on'], $amina['overdue']]);
        $brian = $this->book('Brian');
        $this->assertSame(['5000.00', '0.00'], [$brian['credit']['balance'], $brian['totals']['balance']]);
        $this->assertBooksAddUp();

        // The same file again: both are duplicates now.
        $again = $this->post('/api/v1/imports/opening_balances', ['file' => $file(array_slice($lines, 0, 3))], ['Accept' => 'application/json'])->assertCreated()->json();
        $this->assertSame(['rows' => 2, 'ready' => 0, 'errors' => 0, 'duplicates' => 2], $again['totals']);

        // A removed plan part that credit paid: the credit goes back, nothing is lost.
        [$term1, $term2] = $this->planIds();
        $this->plan([['Term 1', '15000', '2026-09-05', $term1], ['Term 2', '15000.50', '2027-01-05', $term2]])->assertOk();
        $this->assertSame('19999.50', $this->book('Brian')['credit']['balance']);
        $this->assertBooksAddUp();

        // A changed amount that credit paid: the new amount is used and paid from the credit again (19,999.50 + 15,000.50 − 16,000.00).
        $this->plan([['Term 1', '15000', '2026-09-05', $term1], ['Term 2', '16000', '2027-01-05', $term2]])->assertOk();
        $this->assertSame(['16000.00', '16000.00'], [$this->account('Brian')['Tuition · Term 2']['amount'], $this->account('Brian')['Tuition · Term 2']['paid']]);
        $this->assertSame('19000.00', $this->book('Brian')['credit']['balance']);
        $this->assertBooksAddUp();
    }

    /**
     * @return list<string> instalment ids of Grade 1 tuition, in order
     */
    private function planIds(): array
    {
        $setup = $this->getJson('/api/v1/fees/setup?year='.$this->year)->assertOk()->json();

        return array_column(collect($setup['plans'])->where('class', $this->grade1)->firstOrFail()['instalments'], 'id');
    }
}
