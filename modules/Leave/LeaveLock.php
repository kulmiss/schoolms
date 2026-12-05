<?php

declare(strict_types=1);

namespace Modules\Leave;

use Modules\Leave\Models\LeaveRequest;

/**
 * Another module (payroll) can say an approved leave may no longer be cancelled, e.g. when the pay for
 * its days is already approved. Bind an implementation and tag it with TAG.
 */
interface LeaveLock
{
    public const TAG = 'leave.locks';

    public function locks(LeaveRequest $request): bool;
}
