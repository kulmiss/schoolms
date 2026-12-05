<?php

declare(strict_types=1);

namespace App\Money;

use App\Models\School;

/**
 * Has the school recorded any money (fees, payments, expenses)? Then its one currency may not
 * change: every stored amount is in it. Money modules (Fees) give the real answer.
 */
interface MoneyInUse
{
    public function inUse(School $school): bool;
}
