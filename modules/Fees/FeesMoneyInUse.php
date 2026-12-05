<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Models\School;
use App\Money\MoneyInUse;
use Modules\Fees\Models\FeeInstalment;
use Modules\Fees\Models\StudentCharge;

/** The school's currency is fixed once a fee plan has an amount or a student owes anything. */
final class FeesMoneyInUse implements MoneyInUse
{
    public function inUse(School $school): bool
    {
        return FeeInstalment::query()->withoutGlobalScopes()->where('school_id', $school->id)->exists()
            || StudentCharge::query()->withoutGlobalScopes()->where('school_id', $school->id)->exists();
    }
}
