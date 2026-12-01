<?php

declare(strict_types=1);

namespace Modules\Timetable\Providers;

use App\Modules\ModuleServiceProvider;

final class TimetableServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'timetable';
    }
}
