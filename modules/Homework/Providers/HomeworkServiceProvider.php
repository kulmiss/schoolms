<?php

declare(strict_types=1);

namespace Modules\Homework\Providers;

use App\Modules\ModuleServiceProvider;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use App\Portal\PortalCards;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Homework\Console\SendHomeworkReminders;
use Modules\Homework\HomeworkBook;
use Modules\Homework\Models\Homework;
use Modules\Homework\Portal\HomeworkCard;

/** Loads Homework: alerts (posted, due tomorrow), the portal card, the recycle bin and the hourly reminder job. */
final class HomeworkServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'homework';
    }

    public function boot(): void
    {
        parent::boot();

        $types = $this->app->make(NotificationTypes::class);
        $types->register(new NotificationType(HomeworkBook::POSTED_PARENT, 'homework.notify.postedKind', 'parent', [Channel::APP, Channel::PUSH], feature: 'homework'));
        $types->register(new NotificationType(HomeworkBook::POSTED_STUDENT, 'homework.notify.postedKind', 'student', [Channel::APP, Channel::PUSH], feature: 'homework'));
        $types->register(new NotificationType(HomeworkBook::DUE_PARENT, 'homework.notify.dueKind', 'parent', [Channel::APP, Channel::PUSH], feature: 'homework'));
        $types->register(new NotificationType(HomeworkBook::DUE_STUDENT, 'homework.notify.dueKind', 'student', [Channel::APP, Channel::PUSH], feature: 'homework'));

        $this->app->make(PortalCards::class)->register('homework.child', 'homework', HomeworkCard::class, ['parent', 'student']);
        $this->app->make(RecycleBin::class)
            ->register(new RecycleType(key: 'homework', model: Homework::class, label: 'recycle.types.homework', managePermission: 'homework.manage'));

        if ($this->app->runningInConsole()) {
            $this->commands([SendHomeworkReminders::class]);
        }

        // Hourly: each school is reminded at its own hour, once a day.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('homework:send-reminders')->hourly()->withoutOverlapping()->onOneServer();
        });
    }
}
