<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\School;
use App\Models\User;
use App\Reports\ReportCatalog;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportTable;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Modules\Academic\Models\Section;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** Ready-made reports: who sees them, what they take, and the CSV, Excel and PDF files. */
final class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->app->make(ReportCatalog::class)->register('fees.zz_test', SampleReport::class);
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'currency' => 'KES', 'calendar' => 'gregorian', 'date_format' => 'DD/MM/YYYY']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();
    }

    private function url(string $suffix = '', array $query = ['from' => '2026-10-01', 'to' => '2026-10-20']): string
    {
        return '/api/v1/reports/fees.zz_test'.$suffix.'?'.http_build_query($query);
    }

    public function test_the_list_shows_reports_by_module_and_right(): void
    {
        $keys = fn (): array => array_column($this->getJson('/api/v1/reports')->assertOk()->json('data'), 'key');
        $this->assertContains('fees.zz_test', $keys());
        $this->assertSame(['key' => 'fees.zz_test', 'title' => 'Sample', 'description' => 'A sample report.', 'filters' => ['range', 'section']],
            collect($this->getJson('/api/v1/reports')->json('data'))->firstWhere('key', 'fees.zz_test'));

        // Without the right: not listed, not shown, not downloaded.
        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp();
        $this->assertNotContains('fees.zz_test', $keys());
        $this->getJson($this->url())->assertNotFound();
        $this->get($this->url('/download', ['format' => 'csv', 'from' => '2026-10-01', 'to' => '2026-10-20']))->assertNotFound();

        // The module switched off: gone for the owner too.
        $this->switchTo($this->owner)->fromApp();
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'fees', false);
        $this->assertNotContains('fees.zz_test', $keys());
        $this->getJson('/api/v1/reports/nothing.here')->assertNotFound();
    }

    public function test_the_menu_shows_reports_to_people_who_have_one(): void
    {
        $reports = fn (): array => array_values(array_filter($this->getJson('/api/v1/auth/me')->assertOk()->json('menu'), fn (array $i): bool => $i['key'] === 'reports'));
        $this->assertSame([['key' => 'reports', 'module' => 'core', 'label' => 'nav.reports', 'path' => '/reports', 'icon' => 'chart', 'group' => 'general']], $reports());

        // A teacher has no report right (taking attendance or entering marks is not enough).
        $this->switchTo($this->withRole($this->school, DefaultRoles::TEACHER))->fromApp();
        $this->assertSame([], $reports());
        $this->assertSame([], $this->getJson('/api/v1/reports')->assertOk()->json('data'));
    }

    public function test_choices_are_checked(): void
    {
        $this->getJson($this->url('', []))->assertJsonValidationErrors(['from', 'to']);
        $this->getJson($this->url('', ['from' => '2026-10-20', 'to' => '2026-10-19']))->assertJsonValidationErrors('to');
        $this->getJson($this->url('', ['from' => '2025-10-19', 'to' => '2026-10-20']))->assertJsonValidationErrors('to');
        $this->getJson($this->url('', ['from' => '2025-10-20', 'to' => '2026-10-20']))->assertOk();
        $this->getJson($this->url('', ['from' => '2026-10-01', 'to' => '2026-10-20', 'section' => str_repeat('A', 26)]))->assertJsonValidationErrors('section');
        $this->getJson($this->url('/download', ['format' => 'docx', 'from' => '2026-10-01', 'to' => '2026-10-20']))->assertJsonValidationErrors('format');

        // A section of another school is "not found" here.
        $other = $this->makeSchool();
        $foreign = $this->inSchool($other, fn (): string => Section::factory()->create()->ulid);
        $this->getJson($this->url('', ['from' => '2026-10-01', 'to' => '2026-10-20', 'section' => $foreign]))->assertJsonValidationErrors('section');
        $mine = $this->inSchool($this->school, fn (): string => Section::factory()->create()->ulid);
        $this->getJson($this->url('', ['from' => '2026-10-01', 'to' => '2026-10-20', 'section' => $mine]))->assertOk()->assertJsonPath('subtitle', 'With a class');
    }

    public function test_the_screen_shows_values_the_schools_way(): void
    {
        $this->getJson($this->url())->assertOk()->assertExactJson([
            'title' => 'Sample', 'subtitle' => '2026-10-01 – 2026-10-20',
            'columns' => [['label' => 'Name', 'type' => 'text'], ['label' => 'Count', 'type' => 'number'], ['label' => 'Paid', 'type' => 'money'],
                ['label' => 'Rate', 'type' => 'percent'], ['label' => 'Day', 'type' => 'date']],
            'rows' => [['=SUM(A1)', '1,200', '1,250.50 KES', '66.7%', '05/10/2026'], ['Brian', '0', '0.05 KES', '100%', '–']],
            'totals' => ['Total', '1,200', '1,250.55 KES', '–', '–'],
        ]);
    }

    public function test_csv_is_safe_exact_and_numbers_stay_numbers(): void
    {
        $response = $this->get($this->url('/download', ['format' => 'csv', 'from' => '2026-10-01', 'to' => '2026-10-20']))->assertOk();
        $this->assertSame('attachment; filename="sample-2026-10-20.csv"', $response->headers->get('Content-Disposition'));
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
        $this->assertSame("\u{FEFF}Name,Count,Paid,Rate,Day\n'=SUM(A1),1200,1250.50,66.7,2026-10-05\nBrian,0,0.05,100,\nTotal,1200,1250.55,,\n", $response->getContent());
    }

    public function test_excel_keeps_numbers_and_the_pdf_is_a_pdf(): void
    {
        $response = $this->get($this->url('/download', ['format' => 'xlsx', 'from' => '2026-10-01', 'to' => '2026-10-20']))->assertOk();
        $path = (string) tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, (string) $response->getContent());
        $reader = new Reader;
        $reader->open($path);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            $this->assertSame('Sample', $sheet->getName());
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }

        $reader->close();
        @unlink($path);
        $this->assertSame(['Name', 'Count', 'Paid', 'Rate', 'Day'], $rows[0]);
        $this->assertSame(["'=SUM(A1)", 1200, 1250.5, 66.7, '2026-10-05'], $rows[1]);
        $this->assertSame(['Total', 1200, 1250.55, '', ''], array_map(fn ($v) => $v ?? '', $rows[3]));

        $pdf = $this->get($this->url('/download', ['format' => 'pdf', 'from' => '2026-10-01', 'to' => '2026-10-20']))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
    }

    public function test_a_row_must_fit_the_columns(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ReportTable('x', null, [new ReportColumn('A')], [['a', 'b']]);
    }
}

final class SampleReport implements ReportDefinition
{
    public function key(): string
    {
        return 'fees.zz_test';
    }

    public function feature(): string
    {
        return 'fees';
    }

    public function permission(): string
    {
        return 'fees.view';
    }

    public function allows(User $viewer): bool
    {
        return true;
    }

    public function title(): string
    {
        return 'Sample';
    }

    public function description(): string
    {
        return 'A sample report.';
    }

    public function filters(): array
    {
        return ['range', 'section'];
    }

    public function build(User $viewer, ReportFilters $filters): ReportTable
    {
        return new ReportTable('Sample', $filters->sectionId !== null ? 'With a class' : $filters->from.' – '.$filters->to,
            [new ReportColumn('Name'), new ReportColumn('Count', 'number'), new ReportColumn('Paid', 'money'), new ReportColumn('Rate', 'percent'), new ReportColumn('Day', 'date')],
            [['=SUM(A1)', 1200, 125050, 66.7, '2026-10-05'], ['Brian', 0, 5, 100.0, null]],
            ['Total', 1200, 125055, null, null]);
    }
}
