<?php

declare(strict_types=1);

namespace Modules\Timetable\Providers;

use App\Modules\ModuleServiceProvider;
use App\Portal\PortalCards;
use Modules\Timetable\Portal\TodayCard;

final class TimetableServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'timetable';
    }

    public function boot(): void
    {
        parent::boot();
        // Student portal: today's lessons.
        $this->app->make(PortalCards::class)->register('timetable.today', 'timetable', TodayCard::class, ['student']);
    }
}
