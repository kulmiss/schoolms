<?php

declare(strict_types=1);

namespace App\Money;

use App\Models\School;

/** No money module: nothing is recorded, so the currency may change. */
final class NoMoneyInUse implements MoneyInUse
{
    public function inUse(School $school): bool
    {
        return false;
    }
}
