<?php

declare(strict_types=1);

namespace Modules\Payroll\Providers;

use App\Modules\ModuleServiceProvider;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use Modules\Leave\LeaveLock;
use Modules\Payroll\PayrollDesk;
use Modules\Payroll\PayrollLeaveLock;

/** Loads Payroll: the "payslip ready" alert and the leave lock for approved months. */
final class PayrollServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'payroll';
    }

    public function register(): void
    {
        $this->app->tag([PayrollLeaveLock::class], LeaveLock::TAG);
    }

    public function boot(): void
    {
        parent::boot();
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'payroll');

        $this->app->make(NotificationTypes::class)
            ->register(new NotificationType(PayrollDesk::PAYSLIP_READY, 'payroll.notify.kind', 'staff', [Channel::APP, Channel::PUSH], feature: 'payroll'));
    }
}
