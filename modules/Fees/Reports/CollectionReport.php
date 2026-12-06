<?php

declare(strict_types=1);

namespace Modules\Fees\Reports;

use App\Models\User;
use App\Reports\ReportColumn;
use App\Reports\ReportDefinition;
use App\Reports\ReportFilters;
use App\Reports\ReportTable;
use Modules\Academic\Models\AcademicYear;
use Modules\Fees\Collection;
use Modules\Fees\Debtors;

/** This school year's fees per class: charged, collected, still owed, overdue and the share collected. */
final class CollectionReport implements ReportDefinition
{
    public function __construct(private readonly Collection $collection, private readonly Debtors $debtors) {}

    public function key(): string
    {
        return 'fees.collection';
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
        return (string) __('Collected vs owed');
    }

    public function description(): string
    {
        return (string) __('Fees charged, collected and still owed per class this school year.');
    }

    public function filters(): array
    {
        return [];
    }

    public function build(User $viewer, ReportFilters $filters): ReportTable
    {
        $year = AcademicYear::query()->where('is_current', true)->first();
        $data = $year === null ? ['classes' => [], 'totals' => null] : $this->collection->forYear($viewer, $year, $this->debtors->today());
        // The share collected, one decimal, half up in whole numbers (as the page).
        $share = fn (array $r): ?float => $r['charged'] <= 0 ? null : intdiv($r['collected'] * 2000 + $r['charged'], 2 * $r['charged']) / 10;
        $line = fn (array $r, string $name): array => [$name, $r['charged'], $r['collected'], $r['owed'], $r['overdue'], $share($r)];

        return new ReportTable(
            $this->title(),
            $year?->name,
            [new ReportColumn((string) __('Class')), new ReportColumn((string) __('Charged'), 'money'), new ReportColumn((string) __('Collected'), 'money'),
                new ReportColumn((string) __('Owed'), 'money'), new ReportColumn((string) __('Overdue'), 'money'), new ReportColumn((string) __('Collected share'), 'percent')],
            array_map(fn (array $c): array => $line($c, (string) ($c['name'] ?? '—')), $data['classes']),
            $data['classes'] === [] || $data['totals'] === null ? null : $line($data['totals'], (string) __('Total')),
        );
    }
}
