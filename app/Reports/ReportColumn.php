<?php

declare(strict_types=1);

namespace App\Reports;

use InvalidArgumentException;

/** One column of a report: its heading (already translated) and what its values are. */
final class ReportColumn
{
    /** text: string · number: int · money: int minor units (cents) · percent: float 0–100 · date: Y-m-d */
    public const TYPES = ['text', 'number', 'money', 'percent', 'date'];

    public function __construct(public readonly string $label, public readonly string $type = 'text')
    {
        in_array($type, self::TYPES, true) || throw new InvalidArgumentException("Unknown column type [$type].");
    }
}
