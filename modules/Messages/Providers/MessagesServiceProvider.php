<?php

declare(strict_types=1);

namespace Modules\Messages\Providers;

use App\Modules\ModuleServiceProvider;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Messages\Console\SendMessageAlerts;
use Modules\Messages\Inbox;

/** Loads the Messages module: kinds of alerts, and the job that sends staff alerts when office hours start. */
final class MessagesServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'messages';
    }

    public function boot(): void
    {
        parent::boot();

        $types = $this->app->make(NotificationTypes::class);
        $types->register(new NotificationType(Inbox::TO_PARENT, 'messages.notify.toParent', 'parent', [Channel::APP, Channel::PUSH, Channel::EMAIL],
            feature: 'messages'));
        $types->register(new NotificationType(Inbox::TO_STAFF, 'messages.notify.toStaff', 'staff', [Channel::APP, Channel::PUSH], feature: 'messages'));

        if ($this->app->runningInConsole()) {
            $this->commands([SendMessageAlerts::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('messages:send-alerts')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
        });
    }
}
