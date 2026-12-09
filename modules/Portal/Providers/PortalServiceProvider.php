<?php

declare(strict_types=1);

namespace Modules\Portal\Providers;

use App\Modules\ModuleServiceProvider;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use Modules\Portal\RequestDesk;

/** Loads the parent portal module. Cards come from the other modules (core PortalCards). */
final class PortalServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'portal';
    }

    public function boot(): void
    {
        parent::boot();

        $types = $this->app->make(NotificationTypes::class);
        $types->register(new NotificationType(RequestDesk::NEW, 'portal.notify.new', 'staff', [Channel::APP, Channel::PUSH], feature: 'portal'));
        $types->register(new NotificationType(RequestDesk::DECIDED, 'portal.notify.decided', 'parent', [Channel::APP, Channel::PUSH, Channel::EMAIL],
            feature: 'portal'));
    }
}
