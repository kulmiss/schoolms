<?php

declare(strict_types=1);

namespace Modules\Calendar\Providers;

use App\Modules\ModuleServiceProvider;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Modules\Calendar\Models\Event;
use Modules\Calendar\Models\Holiday;

final class CalendarServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'calendar';
    }

    public function boot(): void
    {
        parent::boot();

        $bin = $this->app->make(RecycleBin::class);
        $bin->register(new RecycleType(key: 'holiday', model: Holiday::class, label: 'recycle.types.holiday', managePermission: 'calendar.manage'));
        $bin->register(new RecycleType(key: 'event', model: Event::class, label: 'recycle.types.event', managePermission: 'calendar.manage'));
    }
}
