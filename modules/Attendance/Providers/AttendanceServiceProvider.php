<?php

declare(strict_types=1);

namespace Modules\Attendance\Providers;

use App\Modules\ModuleServiceProvider;

final class AttendanceServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'attendance';
    }
}
