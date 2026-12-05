<?php

declare(strict_types=1);

namespace Modules\Leave\Providers;

use App\Modules\ModuleServiceProvider;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use Modules\Leave\LeaveBook;

/** Loads Staff leave: alerts to approvers and back to the person. */
final class LeaveServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'leave';
    }

    public function boot(): void
    {
        parent::boot();

        $types = $this->app->make(NotificationTypes::class);
        $types->register(new NotificationType(LeaveBook::NEW_REQUEST, 'leave.notify.newKind', 'staff', [Channel::APP, Channel::PUSH], feature: 'leave'));
        $types->register(new NotificationType(LeaveBook::DECIDED, 'leave.notify.decidedKind', 'staff', [Channel::APP, Channel::PUSH], feature: 'leave'));
    }
}
