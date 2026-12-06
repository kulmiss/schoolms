<?php

declare(strict_types=1);

namespace App\Reports;

use App\Models\School;
use App\Money\Money;
use App\Pdf\PdfRenderer;
use App\Schools\SchoolBrand;
use App\Schools\SchoolDates;
use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Writes a report as CSV, Excel or PDF.
 *  - CSV and Excel keep numbers as numbers (money as 1250.50, percent as 91.5, dates as 2026-10-20) so they
 *    can be sorted and added up. Text that a spreadsheet could run as a formula gets a leading apostrophe.
 *  - PDF shows the school's way: money with the currency, dates in its calendar and format.
 */
final class ReportExporter
{
    public const FORMATS = ['csv', 'xlsx', 'pdf'];

    public function __construct(private readonly PdfRenderer $pdf, private readonly SchoolBrand $brand) {}

    public function csv(ReportTable $table, School $school): string
    {
        $out = fopen('php://temp', 'w+');
        assert($out !== false);
        fwrite($out, "\u{FEFF}");
        fputcsv($out, array_map(fn (ReportColumn $c): string => self::safe($c->label), $table->columns), escape: '');

        foreach ([...$table->rows, ...($table->totals === null ? [] : [$table->totals])] as $row) {
            // Money stays exact text in CSV (1250.50, never 1250.5).
            fputcsv($out, array_map(fn ($value, ReportColumn $c): string => $c->type === 'money' && $value !== null
                ? Money::toDecimal((int) $value, $school->currency) : (string) $this->plain($value, $c, $school), $row, $table->columns), escape: '');
        }

        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    public function xlsx(ReportTable $table, School $school): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'rep');
        $bold = (new Style)->setFontBold();
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        // A sheet name may not be longer than 31 characters or hold some signs.
        $writer->getCurrentSheet()->setName(mb_substr((string) preg_replace('/[\\\\\/?*:\[\]]/', ' ', $table->title), 0, 31));
        $writer->addRow(Row::fromValues(array_map(fn (ReportColumn $c): string => self::safe($c->label), $table->columns), $bold));

        foreach ($table->rows as $row) {
            $writer->addRow(new Row(array_map(fn ($value, ReportColumn $c): Cell => Cell::fromValue($this->plain($value, $c, $school)), $row, $table->columns)));
        }

        if ($table->totals !== null) {
            $writer->addRow(new Row(array_map(fn ($value, ReportColumn $c): Cell => Cell::fromValue($this->plain($value, $c, $school)), $table->totals, $table->columns), $bold));
        }

        $writer->close();
        $content = (string) file_get_contents($path);
        @unlink($path);

        return $content;
    }

    public function pdf(ReportTable $table, School $school): string
    {
        $shown = fn (array $row): array => array_map(fn ($value, ReportColumn $c): string => $this->shown($value, $c, $school), $row, $table->columns);
        $html = view('reports.table', [
            'school' => ['name' => $school->name, 'color' => $this->brand->color($school), 'logo' => $this->brand->logoDataUri($school)],
            'title' => $table->title,
            'subtitle' => $table->subtitle,
            'printed' => SchoolDates::day($school, CarbonImmutable::now($school->timezone)->toDateString()),
            'columns' => $table->columns,
            'rows' => array_map($shown, $table->rows),
            'totals' => $table->totals === null ? null : $shown($table->totals),
        ])->render();

        // Wide reports go sideways.
        return $this->pdf->render([$html], 'A4', $table->title, count($table->columns) > 6);
    }

    /**
     * For the screen: every cell written the school's way (as in the PDF).
     *
     * @return array{rows: list<list<string>>, totals: list<string>|null}
     */
    public function screen(ReportTable $table, School $school): array
    {
        $shown = fn (array $row): array => array_map(fn ($value, ReportColumn $c): string => $this->shown($value, $c, $school), $row, $table->columns);

        return ['rows' => array_map($shown, $table->rows), 'totals' => $table->totals === null ? null : $shown($table->totals)];
    }

    /** For CSV and Excel: numbers stay numbers. */
    private function plain(string|int|float|null $value, ReportColumn $column, School $school): string|int|float|null
    {
        if ($value === null) {
            return null;
        }

        return match ($column->type) {
            'money' => (float) Money::toDecimal((int) $value, $school->currency),
            'number' => (int) $value,
            'percent' => (float) $value,
            default => self::safe((string) $value),
        };
    }

    /** For the PDF and the screen: the school's way. */
    private function shown(string|int|float|null $value, ReportColumn $column, School $school): string
    {
        if ($value === null) {
            return '–';
        }

        return match ($column->type) {
            'money' => Money::format((int) $value, $school->currency),
            'number' => number_format((int) $value),
            'percent' => rtrim(rtrim(number_format((float) $value, 1, '.', ','), '0'), '.').'%',
            'date' => SchoolDates::day($school, (string) $value),
            default => (string) $value,
        };
    }

    /** A spreadsheet must never run a cell as a formula. */
    private static function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
