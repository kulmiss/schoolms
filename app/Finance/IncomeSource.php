<?php

declare(strict_types=1);

namespace App\Finance;

/**
 * A module that brings money in (e.g. Fees) tells the income vs expenses report how much, per
 * month (D117). Modules plug in through IncomeSources; the core never knows them by name.
 */
interface IncomeSource
{
    /**
     * Money per month between two school days (both included), whole minor units, signed
     * (money given back is below 0). label = a text key the screen translates; name = the same in
     * plain words (for files).
     *
     * @return list<array{key: string, label: string, name: string, months: array<string, int>}> months keyed "YYYY-MM"
     */
    public function lines(string $from, string $to): array;
}
