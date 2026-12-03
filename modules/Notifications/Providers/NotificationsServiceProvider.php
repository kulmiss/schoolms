<?php

declare(strict_types=1);

namespace Modules\Notifications\Providers;

use App\Modules\ModuleServiceProvider;
use App\Notify\Notifier;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Notifications\Console\MakeVapidKeys;
use Modules\Notifications\Console\SendNotifications;
use Modules\Notifications\SchoolNotifier;

final class NotificationsServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'notifications';
    }

    public function register(): void
    {
        $this->app->bind(Notifier::class, SchoolNotifier::class);
    }

    public function boot(): void
    {
        parent::boot();

        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'notifications');

        if ($this->app->runningInConsole()) {
            $this->commands([SendNotifications::class, MakeVapidKeys::class]);
        }

        // The outbox goes out a little every minute (the host runs "schedule:run" every minute).
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('notifications:send')->everyMinute()->withoutOverlapping(10)->onOneServer();
        });
    }
}
