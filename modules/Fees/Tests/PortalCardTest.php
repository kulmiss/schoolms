<?php

declare(strict_types=1);

namespace Modules\Fees\Tests;

use App\Access\DefaultRoles;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Fees\Models\Payment;
use Modules\Fees\Tests\Concerns\FeeScenario;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Tests\TestCase;

/** The fees card on the parent portal (Phase 6 step 5). */
final class PortalCardTest extends TestCase
{
    use FeeScenario, RefreshDatabase;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
        $this->school->update(['date_format' => 'DD/MM/YYYY']);
        // Grade 1: Term 1 15,000.00 (due 2026-09-05), Term 2 15,000.50 (2027-01-05), Term 3 14,999.50 (2027-04-20). Today: 2026-10-20.
        $this->terms()->assertOk();
        $this->parent = $this->withRole($this->school, DefaultRoles::PARENT);
        $this->inSchool($this->school, fn () => StudentGuardian::factory()->create([
            'student_id' => Student::query()->where('ulid', $this->students['Amina'])->value('id'),
            'guardian_id' => Guardian::factory()->create(['user_id' => $this->parent->id])->id,
        ]));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function card(): ?array
    {
        $this->switchTo($this->parent)->fromApp();
        $cards = $this->getJson('/api/v1/portal/children/'.$this->students['Amina'])->assertOk()->json('cards');

        return collect($cards)->firstWhere('key', 'fees.child');
    }

    public function test_what_is_owed_late_and_next(): void
    {
        $this->assertSame([
            ['label' => 'fees.portal.owed', 'value' => '45,000.00 KES'],
            ['label' => 'fees.portal.late', 'value' => '15,000.00 KES', 'tone' => 'bad'],
            ['label' => 'fees.portal.next', 'value' => '15,000.50 KES · 05/01/2027'],
        ], $this->card()['lines'] ?? null);
        $this->assertNull($this->card()['note'] ?? null);

        // Paid Term 1 and part of Term 2.
        $this->switchTo($this->owner)->fromApp();
        $this->pay('Amina', '15500');
        $this->assertSame([
            ['label' => 'fees.portal.owed', 'value' => '29,500.00 KES'],
            ['label' => 'fees.portal.late', 'value' => '0.00 KES', 'tone' => 'good'],
            ['label' => 'fees.portal.next', 'value' => '14,500.50 KES · 05/01/2027'],
        ], $this->card()['lines'] ?? null);
    }

    public function test_the_fee_lock_note(): void
    {
        $this->switchTo($this->owner)->fromApp();
        $this->putJson('/api/v1/fees/lock', ['on' => true, 'minimum' => '0'])->assertOk();
        $this->assertSame('fees.portal.locked', $this->card()['note'] ?? null);
    }

    private function pay(string $name, string $amount): void
    {
        $this->postJson('/api/v1/fees/students/'.$this->students[$name].'/payments', ['amount' => $amount, 'method' => 'cash', 'paid_on' => '2026-10-20'])
            ->assertCreated();
    }

    public function test_the_fees_page_and_receipts_for_own_children_only(): void
    {
        $this->pay('Amina', '1000');
        $this->pay('Brian', '500');
        $receipts = $this->inSchool($this->school, fn (): array => Payment::query()->orderBy('id')->pluck('ulid')->all());

        $this->switchTo($this->parent)->fromApp();
        $page = $this->getJson('/api/v1/fees/portal/'.$this->students['Amina'])->assertOk()->json();
        $this->assertSame(['44000.00', 3, 'MAIN-000001', '1000.00'], [$page['owed'], count($page['charges']), $page['payments'][0]['receipt_no'],
            $page['payments'][0]['amount']]);
        $this->assertSame(['Tuition · Term 1', true], [$page['charges'][0]['description'], $page['charges'][0]['late']]);
        $this->get('/api/v1/fees/portal/'.$this->students['Amina'].'/receipts/'.$receipts[0])->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Brian is not their child; Brian's receipt through Amina is refused too.
        $this->getJson('/api/v1/fees/portal/'.$this->students['Brian'])->assertNotFound();
        $this->get('/api/v1/fees/portal/'.$this->students['Amina'].'/receipts/'.$receipts[1])->assertNotFound();

        // Staff without the portal right.
        $this->switchTo($this->withRole($this->school, DefaultRoles::ACCOUNTANT))->fromApp();
        $this->getJson('/api/v1/fees/portal/'.$this->students['Amina'])->assertForbidden();
    }
}
