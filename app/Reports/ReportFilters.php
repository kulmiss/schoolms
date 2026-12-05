<?php

declare(strict_types=1);

namespace App\Reports;

/** What the person chose: a date range and/or a class section (each report says which it uses). */
final class ReportFilters
{
    public function __construct(
        public readonly ?string $from = null,
        public readonly ?string $to = null,
        public readonly ?int $sectionId = null,
    ) {}
}
