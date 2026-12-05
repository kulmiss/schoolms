<?php

declare(strict_types=1);

namespace App\Reports;

use InvalidArgumentException;

/** A ready-made report's result: what the screen shows and every download contains. */
final class ReportTable
{
    /**
     * @param  list<ReportColumn>  $columns
     * @param  list<list<string|int|float|null>>  $rows  one value per column; null = empty
     * @param  list<string|int|float|null>|null  $totals  a last row in bold, or null
     */
    public function __construct(
        public readonly string $title,
        public readonly ?string $subtitle,
        public readonly array $columns,
        public readonly array $rows,
        public readonly ?array $totals = null,
    ) {
        foreach ([...$rows, ...($totals === null ? [] : [$totals])] as $row) {
            count($row) === count($columns) || throw new InvalidArgumentException('A report row has '.count($row).' values for '.count($columns).' columns.');
        }
    }
}
