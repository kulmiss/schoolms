<?php

declare(strict_types=1);

namespace Modules\Fraud\Providers;

use App\Fraud\FraudAlarm;
use App\Modules\ModuleServiceProvider;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use Modules\Fraud\FraudDesk;

/** Loads Fraud alerts: the real alarm behind the core FraudAlarm, and the owner's alert. */
final class FraudServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'fraud';
    }

    public function register(): void
    {
        parent::register();
        $this->app->bind(FraudAlarm::class, FraudDesk::class);
    }

    public function boot(): void
    {
        parent::boot();
        $this->app->make(NotificationTypes::class)
            ->register(new NotificationType(FraudDesk::ALERT, 'fraud.notify.kind', 'staff', [Channel::APP, Channel::PUSH], feature: 'fraud'));
    }
}
