<?php

declare(strict_types=1);

namespace Modules\Fees\Tests;

use App\Access\DefaultRoles;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Fees\Tests\Concerns\FeeScenario;
use Modules\Students\Models\Student;
use Tests\TestCase;

/** Debtors list and fee reminders (Phase 5 step 5, D96, D113). */
final class DebtorsTest extends TestCase
{
    use FeeScenario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeScenario();
        // Grade 1: Term 1 15,000.00 (due 2026-09-05), Term 2 15,000.50 (2027-01-05), Term 3 14,999.50 (2027-04-20).
        $this->terms()->assertOk();
    }

    private function addCharge(string $name, string $amount, string $due): void
    {
        $this->postJson('/api/v1/fees/students/'.$this->students[$name].'/charges', ['year' => $this->year, 'type' => $this->tuition,
            'description' => "Extra $due", 'amount' => $amount, 'due_on' => $due])->assertOk();
    }

    /**
     * @param  array<string, string>  $query
     */
    private function debtors(array $query = []): TestResponse
    {
        return $this->getJson('/api/v1/fees/debtors?'.http_build_query($query))->assertOk();
    }

    public function test_debtors_most_overdue_first_with_how_late_each_part_is(): void
    {
        // Chris in Grade 2 owes 1,000.00, 19 days late on 20 October.
        $this->students['Chris'] = $this->admit('Chris', '2026-09-01', $this->grade2A);
        $this->plan([['Fee', '1000', '2026-10-01']], $this->grade2)->assertOk();
        // Dina in Grade 1 paid everything: not a debtor.
        $this->students['Dina'] = $this->admit('Dina', '2026-09-01');
        $this->postJson('/api/v1/fees/students/'.$this->students['Dina'].'/payments', ['amount' => '45000', 'method' => 'cash', 'paid_on' => '2026-10-20'])
            ->assertCreated();
        $this->addCharge('Amina', '70', '2026-11-15');
        $this->addCharge('Amina', '40', '2026-12-01');

        // Three months later (20 January 2027). Brian pays Term 1.
        $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00:00', 'Africa/Nairobi'));
        $this->postJson('/api/v1/fees/students/'.$this->students['Brian'].'/payments', ['amount' => '15000', 'method' => 'cash', 'paid_on' => '2027-01-20'])
            ->assertCreated();

        $list = $this->debtors()->json();
        $this->assertSame(['Amina Otieno', 'Brian Otieno', 'Chris Otieno'], array_column($list['data'], 'name'));
        $this->assertSame(3, $list['count']);
        $amina = $list['data'][0];
        // Term 1: 137 days late; Term 2: 15; 70.00: 66; 40.00: 50. Term 3 is not due yet.
        $this->assertSame(['45110.00', '30110.50', '2026-09-05', ['15000.50', '40.00', '70.00', '15000.00'], 'Grade 1 A'],
            [$amina['owed'], $amina['overdue'], $amina['oldest_due'], $amina['ages'], $amina['place']]);
        $this->assertSame(['30000.00', '15000.50', '2027-01-05', ['15000.50', '0.00', '0.00', '0.00']],
            [$list['data'][1]['owed'], $list['data'][1]['overdue'], $list['data'][1]['oldest_due'], $list['data'][1]['ages']]);
        $this->assertSame(['1000.00', ['0.00', '0.00', '0.00', '1000.00'], 'Grade 2 A'],
            [$list['data'][2]['overdue'], $list['data'][2]['ages'], $list['data'][2]['place']]);
        $this->assertSame(['owed' => '76110.00', 'overdue' => '46111.00', 'ages' => ['30001.00', '40.00', '70.00', '16000.00']], $list['totals']);

        // Filters: class, section, smallest amount owed, overdue only.
        $this->assertSame(['Chris Otieno'], array_column($this->debtors(['class' => $this->grade2])->json('data'), 'name'));
        $this->assertSame(['Amina Otieno', 'Brian Otieno'], array_column($this->debtors(['section' => $this->grade1A])->json('data'), 'name'));
        $this->assertSame(['Amina Otieno'], array_column($this->debtors(['minimum' => '30000.01'])->json('data'), 'name'));
        $this->assertSame('45110.00', $this->debtors(['minimum' => '30000.01'])->json('totals.owed'));
        $this->getJson('/api/v1/fees/debtors?minimum=1,000')->assertUnprocessable()->assertJsonValidationErrors('minimum');
        $this->getJson('/api/v1/fees/debtors?class=nope')->assertNotFound();

        // Only overdue: a student who owes only fees not yet due drops out.
        $this->postJson('/api/v1/fees/students/'.$this->students['Brian'].'/payments', ['amount' => '15000.50', 'method' => 'cash', 'paid_on' => '2027-01-20'])
            ->assertCreated();
        $this->assertSame(['Amina Otieno', 'Chris Otieno', 'Brian Otieno'], array_column($this->debtors()->json('data'), 'name'));
        $this->assertSame(['Amina Otieno', 'Chris Otieno'], array_column($this->debtors(['overdue' => '1'])->json('data'), 'name'));
        $this->assertSame(2, $this->debtors(['overdue' => '1'])->json('count'));
    }

    public function test_days_late_are_counted_exactly_at_the_edges(): void
    {
        // Today is 20 October 2026: 30 days late, 31 days late, 1 day late, due today (not late).
        foreach (['10' => '2026-09-20', '20' => '2026-09-19', '30' => '2026-10-19', '40' => '2026-10-20'] as $amount => $due) {
            $this->addCharge('Amina', (string) $amount, $due);
        }

        $this->postJson('/api/v1/fees/students/'.$this->students['Brian'].'/payments', ['amount' => '15000', 'method' => 'cash', 'paid_on' => '2026-10-20'])
            ->assertCreated();
        $this->addCharge('Brian', '5', '2026-10-20');

        $rows = collect($this->debtors()->json('data'))->keyBy('name');
        // Term 1 (45 days late) and 20.00 (31 days) in 31–60; 10.00 (30 days) and 30.00 (1 day) in 1–30.
        $this->assertSame(['45100.00', '15060.00', ['40.00', '15020.00', '0.00', '0.00']],
            [$rows['Amina Otieno']['owed'], $rows['Amina Otieno']['overdue'], $rows['Amina Otieno']['ages']]);
        // Only a fee due today: nothing overdue yet.
        $this->assertSame(['30005.00', '0.00', null], [$rows['Brian Otieno']['owed'], $rows['Brian Otieno']['overdue'], $rows['Brian Otieno']['oldest_due']]);
    }

    public function test_the_debtors_file_has_every_debtor_and_is_safe_to_open(): void
    {
        $this->inSchool($this->school, fn () => Student::query()->where('ulid', $this->students['Brian'])->update(['first_name' => '=HYPERLINK("x")']));
        $csv = $this->get('/api/v1/fees/debtors.csv')->assertOk()->streamedContent();
        $lines = array_map(fn (string $l): array => str_getcsv($l, ',', '"', ''), explode("\n", trim(ltrim($csv, "\u{FEFF}"))));

        $this->assertSame(['Name', 'Number', 'Class', 'Status', 'Owed', 'Overdue', 'Oldest overdue fee', '1–30 days late', '31–60 days late',
            '61–90 days late', 'More than 90 days late'], $lines[0]);
        $this->assertCount(4, $lines);
        // Same overdue, same owed: Amina (admitted first) then Brian, whose name cannot run as a formula.
        $this->assertSame('Amina Otieno', $lines[1][0]);
        $this->assertSame("'=HYPERLINK(\"x\") Otieno", $lines[2][0]);
        $this->assertSame(['Grade 1 A', 'active', '45000.00', '15000.00', '2026-09-05'], array_slice($lines[2], 2, 5));
        $this->assertSame(['Total', '', '', '', '90000.00', '30000.00', '', '0.00', '30000.00', '0.00', '0.00'], $lines[3]);
    }

    public function test_students_in_the_recycle_bin_are_left_out(): void
    {
        $this->assertSame(['Amina Otieno', 'Brian Otieno'], array_column($this->debtors()->json('data'), 'name'));
        $this->deleteJson('/api/v1/students/'.$this->students['Brian'])->assertSuccessful();
        $this->assertSame(['Amina Otieno'], array_column($this->debtors()->json('data'), 'name'));
        $this->assertSame(['Amina Otieno'], array_column($this->getJson('/api/v1/fees/reminders?day=2026-09-12')->json('data'), 'name'));
    }

    public function test_collected_vs_owed_per_class_and_fees_in_the_income_report(): void
    {
        $this->students['Chris'] = $this->admit('Chris', '2026-09-01', $this->grade2A);
        $this->plan([['Fee', '1000', '2026-10-01']], $this->grade2)->assertOk();
        $pay = fn (string $name, string $amount, array $extra = []): TestResponse => $this->postJson('/api/v1/fees/students/'.$this->students[$name].'/payments',
            $extra + ['amount' => $amount, 'method' => 'cash', 'paid_on' => '2026-10-20'])->assertCreated();
        $pay('Amina', '15000');
        $wrong = (string) $pay('Amina', '1')->json('id');
        $this->postJson("/api/v1/fees/payments/$wrong/void", ['reason' => 'Typo'])->assertOk();
        $extra = (string) $pay('Brian', '45500', ['extra' => true])->json('id');
        $refund = (string) $this->postJson("/api/v1/fees/payments/$extra/advance/refuse", ['reason' => 'By mistake'])->assertOk()->json('id');
        $this->postJson("/api/v1/fees/refunds/$refund/paid", ['method' => 'cash', 'paid_on' => '2026-10-20'])->assertOk();
        // A cancelled fee is left out.
        $this->addCharge('Amina', '600', '2026-10-01');
        $this->postJson('/api/v1/fees/charges/'.$this->account('Amina')['Extra 2026-10-01']['id'].'/cancel', ['reason' => 'No trip'])->assertOk();

        $report = $this->getJson('/api/v1/fees/collection')->assertOk()->json();
        $this->assertSame('2026/2027', $report['year']['name']);
        $this->assertSame([
            ['name' => 'Grade 1', 'students' => 2, 'charged' => '90000.00', 'collected' => '60000.00', 'owed' => '30000.00', 'overdue' => '0.00', 'rate' => '66.7'],
            ['name' => 'Grade 2', 'students' => 1, 'charged' => '1000.00', 'collected' => '0.00', 'owed' => '1000.00', 'overdue' => '1000.00', 'rate' => '0.0'],
        ], $report['classes']);
        $this->assertSame(['students' => 3, 'charged' => '91000.00', 'collected' => '60000.00', 'owed' => '31000.00', 'overdue' => '1000.00', 'rate' => '65.9'],
            $report['totals']);
        $this->getJson('/api/v1/fees/collection?year=nope')->assertNotFound();

        // Fees in the income vs expenses report: receipts (not void) and money given back.
        $sources = $this->getJson('/api/v1/finance/report?from=2026-09-01&to=2026-10-31')->assertOk()->json('sources');
        $this->assertSame([['key' => 'fees_received', 'label' => 'fees.income.received', 'months' => ['0.00', '60500.00'], 'total' => '60500.00'],
            ['key' => 'fees_given_back', 'label' => 'fees.income.givenBack', 'months' => ['0.00', '-500.00'], 'total' => '-500.00']], $sources);
        $this->assertSame('60000.00', $this->getJson('/api/v1/finance/report?from=2026-09-01&to=2026-10-31')->json('totals.income_total'));

        // Ready-made reports show the same numbers as these pages.
        $collection = $this->getJson('/api/v1/reports/fees.collection')->assertOk();
        $this->assertSame('2026/2027', $collection->json('subtitle'));
        $this->assertSame([['Grade 1', '90,000.00 KES', '60,000.00 KES', '30,000.00 KES', '0.00 KES', '66.7%'],
            ['Grade 2', '1,000.00 KES', '0.00 KES', '1,000.00 KES', '1,000.00 KES', '0%']], $collection->json('rows'));
        $this->assertSame(['Total', '91,000.00 KES', '60,000.00 KES', '31,000.00 KES', '1,000.00 KES', '65.9%'], $collection->json('totals'));

        $debtors = $this->getJson('/api/v1/reports/fees.debtors')->assertOk();
        $page = $this->getJson('/api/v1/fees/debtors')->assertOk()->json();
        $this->assertSame(array_column($page['data'], 'name'), array_column($debtors->json('rows'), 0));
        $this->assertNotEmpty($page['data']);
        $this->assertSame(count($page['data']), count($debtors->json('rows')));

        $income = $this->getJson('/api/v1/reports/finance.income?from=2026-09-01&to=2026-10-31')->assertOk();
        $this->assertSame([['September 2026', '0.00 KES', '0.00 KES', '0.00 KES'], ['October 2026', '60,000.00 KES', '0.00 KES', '60,000.00 KES']],
            $income->json('rows'));
    }

    public function test_only_people_with_fees_access_see_debtors(): void
    {
        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp();
        $this->getJson('/api/v1/fees/debtors')->assertForbidden();
        $this->get('/api/v1/fees/debtors.csv')->assertForbidden();
        $this->getJson('/api/v1/fees/reminders')->assertForbidden();
        $this->getJson('/api/v1/fees/collection')->assertForbidden();
        $this->getJson('/api/v1/reports/fees.debtors')->assertNotFound();
        $this->getJson('/api/v1/reports/fees.collection')->assertNotFound();
    }

    public function test_reminders_follow_the_schools_schedule(): void
    {
        $reminders = fn (string $day): array => $this->getJson("/api/v1/fees/reminders?day=$day")->assertOk()->json();

        // Starts with 7 days before, the due day, 7 and 30 days late (D113).
        $this->assertSame([-7, 0, 7, 30], $reminders('2026-10-20')['schedule']);
        $this->assertSame([], $reminders('2026-10-20')['data']);
        // Term 1 is due 2026-09-05: 7 days late on the 12th.
        $late = $reminders('2026-09-12')['data'];
        $this->assertSame(['Amina Otieno', 'Brian Otieno'], array_column($late, 'name'));
        $this->assertSame([['description' => 'Tuition · Term 1', 'due_on' => '2026-09-05', 'balance' => '15000.00', 'offset' => 7]], $late[0]['items']);
        $this->assertSame('15000.00', $late[0]['total']);

        // A student who paid gets none; part paid: only what is still owed.
        $this->postJson('/api/v1/fees/students/'.$this->students['Brian'].'/payments', ['amount' => '15000', 'method' => 'cash', 'paid_on' => '2026-10-20'])
            ->assertCreated();
        $this->postJson('/api/v1/fees/students/'.$this->students['Amina'].'/payments', ['amount' => '14000', 'method' => 'cash', 'paid_on' => '2026-10-20'])
            ->assertCreated();
        $this->assertSame([['Amina Otieno', '1000.00']], array_map(fn (array $r): array => [$r['name'], $r['total']], $reminders('2026-09-12')['data']));
        // Term 2 (2027-01-05): 7 days before is 2026-12-29.
        $before = $reminders('2026-12-29')['data'];
        $this->assertSame(['Amina Otieno', 'Brian Otieno'], array_column($before, 'name'));
        $this->assertSame([['description' => 'Tuition · Term 2', 'due_on' => '2027-01-05', 'balance' => '15000.50', 'offset' => -7]], $before[0]['items']);
        $this->assertSame('15000.50', $before[1]['total']);

        // The school changes its schedule (people who manage fees); bad days are refused.
        $save = fn (array $days): TestResponse => $this->putJson('/api/v1/fees/reminders/schedule', ['days' => $days]);
        $save([3, 3])->assertUnprocessable();
        $save([-61])->assertUnprocessable();
        $save([366])->assertUnprocessable();
        $save([1, 2, 3, 4, 5, 6, 7, 8, 9])->assertUnprocessable();
        $save(['x'])->assertUnprocessable();
        $save([10, -3])->assertOk()->assertExactJson(['schedule' => [-3, 10]]);
        $this->assertSame([], $reminders('2026-12-29')['data']);
        $this->assertSame(['Amina Otieno', 'Brian Otieno'], array_column($reminders('2027-01-02')['data'], 'name'));
        $save([])->assertOk()->assertExactJson(['schedule' => []]);
        $this->assertSame([], $reminders('2027-01-02')['data']);

        $this->switchTo($this->withRole($this->school, DefaultRoles::VICE_PRINCIPAL))->fromApp();
        $this->getJson('/api/v1/fees/reminders')->assertOk();
        $save([0])->assertForbidden();
    }
}
