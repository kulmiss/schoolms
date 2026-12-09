<?php

declare(strict_types=1);

namespace Modules\Notifications\Providers;

use App\Models\User;
use App\Modules\ModuleServiceProvider;
use App\Notify\Notifier;
use App\Onboarding\OnboardingSteps;
use App\Operations\WatchdogChecks;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Notifications\Console\MakeVapidKeys;
use Modules\Notifications\Console\SendNotifications;
use Modules\Notifications\Models\PushSubscription;
use Modules\Notifications\SchoolNotifier;
use Modules\Notifications\Watchdog\LowCreditsCheck;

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
        $this->app->make(WatchdogChecks::class)->register('notifications.credits', LowCreditsCheck::class);
        $this->app->make(OnboardingSteps::class)->register('notifications.push', 'notifications', null, OnboardingSteps::ANYONE, '/settings/notifications', 85,
            fn (User $user): bool => PushSubscription::query()->where('user_id', $user->id)->exists());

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
