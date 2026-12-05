<?php

declare(strict_types=1);

namespace Modules\Fees\Tests\Concerns;

use App\Access\DefaultRoles;
use App\Models\Branch;
use App\Models\School;
use App\Models\User;
use App\Stats\Stats;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Modules\Fees\Models\CreditEntry;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\PaymentAllocation;
use Modules\Fees\Models\StudentCharge;
use Modules\Fees\Stats\FeesStats;
use Modules\Students\Models\Student;

/** The same small school for every fees test. Today is 2026-10-20 (Nairobi). */
trait FeeScenario
{
    private School $school;

    private User $owner;

    private string $year;

    private string $grade1;

    private string $grade1A;

    private string $grade2;

    private string $grade2A;

    private string $tuition;

    /** @var array<string, string> first name => id */
    private array $students = [];

    /** A KES school with Grade 1 and Grade 2 (section A each), Amina and Brian in Grade 1 A, and a Tuition fee type. */
    protected function makeScenario(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'currency' => 'KES']);
        // Like every school made by sign-up: a main branch (receipt numbers run per branch).
        $this->inSchool($this->school, fn () => Branch::query()->create(['name' => 'Main', 'code' => 'MAIN', 'is_main' => true]));
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();

        $this->year = (string) $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])
            ->assertCreated()->json('id');
        foreach (['Grade 1' => 'grade1', 'Grade 2' => 'grade2'] as $name => $field) {
            $class = $this->postJson('/api/v1/academic/classes', ['name' => $name, 'level' => 'primary'])->assertCreated()->json();
            $this->{$field} = (string) $class['id'];
            $this->{$field.'A'} = (string) $class['sections'][0]['id'];
        }

        foreach (['Amina', 'Brian'] as $name) {
            $this->students[$name] = $this->admit($name, '2026-09-01');
        }

        $this->tuition = (string) $this->postJson('/api/v1/fees/types', ['name' => 'Tuition', 'code' => 'tui'])->assertCreated()->json('id');
    }

    /**
     * Dashboard money totals per day: day => "dim metric" => cents.
     *
     * @return array<string, array<string, int>>
     */
    private function moneyDays(string $from, string $to): array
    {
        return $this->inSchool($this->school, function () use ($from, $to): array {
            $days = [];

            foreach (app(Stats::class)->daily(FeesStats::KEY, $from, $to) as $row) {
                $days[$row['on_date']][trim($row['dim'].' '.$row['metric'])] = $row['value'];
            }

            return $days;
        });
    }

    private function admit(string $name, string $on, ?string $section = null): string
    {
        return (string) $this->postJson('/api/v1/students', [
            'first_name' => $name, 'last_name' => 'Otieno', 'gender' => 'female', 'date_of_birth' => '2019-03-02',
            'admitted_on' => $on, 'section' => $section ?? $this->grade1A,
        ])->assertCreated()->json('id');
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3?: string|null}>  $lines  name, amount, due, id
     */
    private function plan(array $lines, ?string $class = null, ?string $type = null): TestResponse
    {
        return $this->putJson('/api/v1/fees/plans', ['year' => $this->year, 'class' => $class ?? $this->grade1, 'type' => $type ?? $this->tuition,
            'instalments' => array_map(fn (array $l): array => ['id' => $l[3] ?? null, 'name' => $l[0], 'amount' => $l[1], 'due_on' => $l[2]], $lines)]);
    }

    private function terms(): TestResponse
    {
        return $this->plan([['Term 1', '15000', '2026-09-05'], ['Term 2', '15000.50', '2027-01-05'], ['Term 3', '14999.5', '2027-04-20']]);
    }

    /**
     * @return array<string, array<string, mixed>> description => charge
     */
    private function account(string $name): array
    {
        return collect($this->getJson('/api/v1/fees/students/'.$this->students[$name])->assertOk()->json('charges'))->keyBy('description')->all();
    }

    private function charge(string $name, string $description): StudentCharge
    {
        return $this->inSchool($this->school, fn () => StudentCharge::query()
            ->where('student_id', Student::query()->where('ulid', $this->students[$name])->value('id'))->where('description', $description)->sole());
    }

    /**
     * Every charge's "paid" equals what its live (not void) payments gave it plus the credit that
     * paid it, never more than it costs; and no credit book is below 0.
     */
    private function assertBooksAddUp(): void
    {
        $this->inSchool($this->school, function (): void {
            foreach (StudentCharge::query()->get() as $charge) {
                $given = (int) PaymentAllocation::query()->where('student_charge_id', $charge->id)
                    ->whereIn('payment_id', Payment::query()->whereNull('voided_at')->select('id'))->sum('amount');
                $credit = -(int) CreditEntry::query()->where('student_charge_id', $charge->id)->sum('amount');
                $this->assertSame($given + $credit, $charge->paid, $charge->description);
                $this->assertLessThanOrEqual($charge->amount - $charge->discount, $charge->paid);
            }

            foreach (CreditEntry::query()->selectRaw('student_id, sum(amount) as total')->groupBy('student_id')->pluck('total') as $total) {
                $this->assertGreaterThanOrEqual(0, (int) $total);
            }
        });
    }
}
