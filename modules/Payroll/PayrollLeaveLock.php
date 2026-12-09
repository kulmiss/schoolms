<?php

declare(strict_types=1);

namespace Modules\Payroll;

use Modules\Leave\LeaveLock;
use Modules\Leave\Models\LeaveRequest;

/** Approved leave inside an approved pay month cannot be cancelled: the pay was worked out with it. */
final class PayrollLeaveLock implements LeaveLock
{
    public function __construct(private readonly PayrollDesk $desk) {}

    public function locks(LeaveRequest $request): bool
    {
        return $this->desk->paidDay($request->starts_on->toDateString(), $request->ends_on->toDateString());
    }
}
