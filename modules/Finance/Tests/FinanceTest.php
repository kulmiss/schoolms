<?php

declare(strict_types=1);

namespace Modules\Finance\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Finance\Models\FinanceEntry;
use Tests\TestCase;

/** Expenses, other income and the income vs expenses report (Phase 5 step 6, D114–D117). */
final class FinanceTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private User $accountant;

    /** @var array<string, string> category name => id */
    private array $categories = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'currency' => 'KES']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->switchTo($this->accountant)->fromApp();
        $this->categories = collect($this->getJson('/api/v1/finance/entries')->assertOk()->json('categories'))->pluck('id', 'name')->all();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function record(string $category, string $amount, string $on = '2026-10-20', array $extra = []): TestResponse
    {
        return $this->post('/api/v1/finance/entries', $extra + ['kind' => isset(['Donations' => 1, 'Grants' => 1][$category]) ? 'income' : 'expense',
            'category' => $this->categories[$category] ?? $category, 'amount' => $amount, 'happened_on' => $on, 'method' => 'cash'],
            ['Accept' => 'application/json']);
    }

    private function upload(string $name, string $bytes): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function pdf(): UploadedFile
    {
        return $this->upload('bill.pdf', "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n".str_repeat('0', 2000)."\n%%EOF\n");
    }

    public function test_a_school_starts_with_simple_categories(): void
    {
        $this->assertSame(['Salaries', 'Rent', 'Electricity and water', 'Teaching supplies', 'Repairs', 'Transport', 'Food', 'Other expenses',
            'Donations', 'Uniform and book sales', 'Grants', 'Other income'], array_keys($this->categories));
        // Opening the log again makes no second set.
        $this->assertCount(12, $this->getJson('/api/v1/finance/entries')->json('categories'));
    }

    public function test_the_accountant_records_expenses_and_income_and_everything_is_checked(): void
    {
        $this->record('Rent', '25000', '2026-10-01', ['party' => ' Landlord ', 'note' => 'October'])->assertCreated()
            ->assertJsonPath('amount', '25000.00')->assertJsonPath('party', 'Landlord')->assertJsonPath('category.name', 'Rent')
            ->assertJsonPath('reference', null)->assertJsonPath('has_bill', false);
        $this->record('Donations', '5000.50', '2026-10-02', ['method' => 'mobile', 'reference' => 'MP123'])->assertCreated()
            ->assertJsonPath('kind', 'income');

        $this->record('Rent', '100', '2026-10-20', ['method' => 'bank'])->assertUnprocessable()->assertJsonValidationErrors('reference');
        $this->record('Rent', '100', '2026-10-21')->assertUnprocessable()->assertJsonValidationErrors('happened_on');
        $this->record('Rent', '100', '2025-10-18')->assertUnprocessable()->assertJsonValidationErrors('happened_on');
        $this->record('Rent', '100', '2025-10-19')->assertCreated();
        $this->record('Rent', '0')->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->record('Rent', '1,000')->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->record('Rent', '100', '2026-10-20', ['kind' => 'income'])->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->record('nope', '100')->assertUnprocessable()->assertJsonValidationErrors('category');

        $list = $this->getJson('/api/v1/finance/entries')->assertOk()->json();
        $this->assertSame(3, $list['count']);
        $this->assertSame(['income' => '5000.50', 'expense' => '25100.00'], $list['totals']);
        $this->assertSame(['2026-10-02', '2026-10-01', '2025-10-19'], array_column($list['data'], 'happened_on'));
        $this->assertSame(1, $this->getJson('/api/v1/finance/entries?kind=income')->json('count'));
        $this->assertSame(2, $this->getJson('/api/v1/finance/entries?category='.$this->categories['Rent'])->json('count'));
        $this->assertSame(2, $this->getJson('/api/v1/finance/entries?from=2026-10-01&to=2026-10-31')->json('count'));
    }

    public function test_only_the_owner_and_accountant_record_and_the_principal_only_views(): void
    {
        $this->switchTo($this->owner)->fromApp();
        $this->record('Rent', '10')->assertCreated();

        $this->switchTo($this->withRole($this->school, DefaultRoles::PRINCIPAL))->fromApp();
        $entry = $this->getJson('/api/v1/finance/entries')->assertOk()->json('data.0.id');
        $this->record('Rent', '10')->assertForbidden();
        $this->postJson("/api/v1/finance/entries/$entry/void", ['reason' => 'x'])->assertForbidden();
        $this->postJson('/api/v1/finance/categories', ['kind' => 'expense', 'name' => 'Fuel'])->assertForbidden();

        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp();
        $this->getJson('/api/v1/finance/entries')->assertForbidden();
        $this->getJson('/api/v1/finance/report')->assertForbidden();
    }

    public function test_an_entry_is_never_changed_only_voided_with_a_reason(): void
    {
        $id = (string) $this->record('Repairs', '1200')->assertCreated()->json('id');
        $this->postJson("/api/v1/finance/entries/$id/void", [])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/finance/entries/$id/void", ['reason' => ' Typed twice '])->assertOk()->assertJsonPath('voided.reason', 'Typed twice');
        $this->postJson("/api/v1/finance/entries/$id/void", ['reason' => 'Again'])->assertUnprocessable();
        // Still listed, marked void, and left out of the totals.
        $list = $this->getJson('/api/v1/finance/entries')->json();
        $this->assertSame([1, '0.00'], [$list['count'], $list['totals']['expense']]);
        // There is no way to change or delete it.
        $this->putJson("/api/v1/finance/entries/$id", ['amount' => '1'])->assertClientError();
        $this->deleteJson("/api/v1/finance/entries/$id")->assertClientError();
        $this->assertSame('1200.00', $this->getJson('/api/v1/finance/entries')->json('data.0.amount'));
        $this->assertSame(['finance.expense_voided', 'finance.expense_recorded'], array_slice(array_column(
            $this->switchTo($this->owner)->fromApp()->getJson('/api/v1/activity')->json('data'), 'action'), 0, 2));
    }

    public function test_a_bill_is_kept_private_and_only_for_people_who_see_finance(): void
    {
        $id = (string) $this->record('Food', '800', '2026-10-20', ['bill' => $this->pdf()])->assertCreated()->assertJsonPath('has_bill', true)->json('id');
        $this->assertStringStartsWith('%PDF', (string) $this->get("/api/v1/finance/entries/$id/bill")->assertOk()->streamedContent());
        $this->record('Food', '800', '2026-10-20', ['bill' => $this->upload('bill.pdf', 'just some text, not a bill')])
            ->assertUnprocessable()->assertJsonValidationErrors('bill');
        // A failed entry leaves no stored file behind.
        $this->assertSame(1, $this->inSchool($this->school, fn () => FinanceEntry::query()->count()));
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $this->switchTo($this->withRole($this->school, DefaultRoles::PRINCIPAL))->fromApp();
        $this->get("/api/v1/finance/entries/$id/bill")->assertOk();
        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp();
        $this->get("/api/v1/finance/entries/$id/bill")->assertForbidden();

        // Another school never reaches it.
        $other = $this->makeSchool();
        $this->switchTo($this->withRole($other, DefaultRoles::OWNER))->fromApp();
        $this->get("/api/v1/finance/entries/$id/bill")->assertNotFound();
    }

    public function test_a_bill_is_removed_again_when_the_entry_cannot_be_saved(): void
    {
        // Saving fails after the bill was stored (here: the database refuses the row).
        FinanceEntry::creating(fn () => throw new \RuntimeException('Database down'));
        $this->withoutExceptionHandling();

        try {
            $this->record('Food', '800', '2026-10-20', ['bill' => $this->pdf()]);
            $this->fail('Saving should have failed.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Database down', $e->getMessage());
        } finally {
            FinanceEntry::flushEventListeners();
        }

        $this->assertSame(0, $this->inSchool($this->school, fn () => FinanceEntry::query()->count()));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_categories_can_be_added_renamed_and_deleted_while_entries_keep_them(): void
    {
        $fuel = (string) $this->postJson('/api/v1/finance/categories', ['kind' => 'expense', 'name' => ' Fuel '])->assertCreated()->json('id');
        $this->postJson('/api/v1/finance/categories', ['kind' => 'expense', 'name' => 'fuel'])->assertUnprocessable()->assertJsonValidationErrors('name');
        // The same name is fine for the other kind.
        $this->postJson('/api/v1/finance/categories', ['kind' => 'income', 'name' => 'Fuel'])->assertCreated();
        $this->putJson("/api/v1/finance/categories/$fuel", ['name' => 'Rent'])->assertUnprocessable();
        $this->putJson("/api/v1/finance/categories/$fuel", ['name' => 'Diesel'])->assertOk()->assertJsonPath('name', 'Diesel');
        $this->record($fuel, '300')->assertCreated();

        $this->deleteJson("/api/v1/finance/categories/$fuel")->assertOk();
        $list = $this->getJson('/api/v1/finance/entries')->json();
        $this->assertNotContains('Diesel', array_column($list['categories'], 'name'));
        $this->assertSame('Diesel', $list['data'][0]['category']['name']);
        $this->record($fuel, '300')->assertUnprocessable()->assertJsonValidationErrors('category');
    }

    public function test_income_vs_expenses_per_month(): void
    {
        $this->record('Rent', '25000', '2026-08-01')->assertCreated();
        $this->record('Rent', '25000', '2026-10-01')->assertCreated();
        $this->record('Food', '1000.25', '2026-10-15')->assertCreated();
        $void = (string) $this->record('Food', '999', '2026-10-15')->assertCreated()->json('id');
        $this->postJson("/api/v1/finance/entries/$void/void", ['reason' => 'Wrong'])->assertOk();
        $this->record('Donations', '30000', '2026-09-30')->assertCreated();

        $report = $this->getJson('/api/v1/finance/report?from=2026-08-01&to=2026-10-31')->assertOk()->json();
        $this->assertSame(['2026-08', '2026-09', '2026-10'], $report['months']);
        // No fee receipts yet: the fee lines are there, at 0.
        $this->assertSame(['fees_received', 'fees_given_back'], array_column($report['sources'], 'key'));
        $this->assertSame([['name' => 'Donations', 'months' => ['0.00', '30000.00', '0.00'], 'total' => '30000.00']], $report['income']);
        $this->assertSame([['name' => 'Rent', 'months' => ['25000.00', '0.00', '25000.00'], 'total' => '50000.00'],
            ['name' => 'Food', 'months' => ['0.00', '0.00', '1000.25'], 'total' => '1000.25']], $report['expenses']);
        $this->assertSame(['income' => ['0.00', '30000.00', '0.00'], 'expenses' => ['25000.00', '0.00', '26000.25'],
            'net' => ['-25000.00', '30000.00', '-26000.25'], 'income_total' => '30000.00', 'expenses_total' => '51000.25', 'net_total' => '-21000.25'],
            $report['totals']);

        // Default: the last 12 months up to today.
        $default = $this->getJson('/api/v1/finance/report')->assertOk()->json();
        $this->assertSame(['2025-11-01', '2026-10-20', 12], [$default['from'], $default['to'], count($default['months'])]);
        $this->getJson('/api/v1/finance/report?from=2024-01-01&to=2026-01-31')->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->getJson('/api/v1/finance/report?from=2026-10-02&to=2026-10-01')->assertUnprocessable()->assertJsonValidationErrors('to');

        // Fees module off for the school: no fee lines.
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'fees', false);
        $this->assertSame([], $this->getJson('/api/v1/finance/report?from=2026-08-01&to=2026-10-31')->json('sources'));
    }

    public function test_the_report_file_adds_up_and_is_safe_to_open(): void
    {
        $id = (string) $this->postJson('/api/v1/finance/categories', ['kind' => 'expense', 'name' => '=SUM(A1)'])->assertCreated()->json('id');
        $this->record($id, '40', '2026-10-05')->assertCreated();
        $this->record('Grants', '100', '2026-10-06')->assertCreated();
        $csv = $this->get('/api/v1/finance/report.csv?from=2026-10-01&to=2026-10-31')->assertOk()->streamedContent();
        $lines = array_map(fn (string $l): array => str_getcsv($l, ',', '"', ''), explode("\n", trim(ltrim($csv, "\u{FEFF}"))));

        $this->assertSame([['Line', '2026-10', 'Total'], ['Fees received', '0.00', '0.00'], ['Fees given back', '0.00', '0.00'],
            ['Income: Grants', '100.00', '100.00'], ['All income', '100.00', '100.00'], ['Expense: =SUM(A1)', '40.00', '40.00'],
            ['All expenses', '40.00', '40.00'], ['Left over', '60.00', '60.00']], $lines);
    }
}
