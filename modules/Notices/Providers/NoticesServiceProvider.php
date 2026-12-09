<?php

declare(strict_types=1);

namespace Modules\Notices\Providers;

use App\Modules\ModuleServiceProvider;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use App\Portal\PortalCards;
use Modules\Notices\Portal\NoticesCard;

/** Loads the Notices module and its notification kinds (one per audience, so each person chooses). */
final class NoticesServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'notices';
    }

    public function boot(): void
    {
        parent::boot();
        $this->app->make(PortalCards::class)->register('notices.home', 'notices', NoticesCard::class, ['parent', 'student']);

        $types = $this->app->make(NotificationTypes::class);
        $defaults = [Channel::APP, Channel::PUSH, Channel::EMAIL];
        $types->register(new NotificationType('notices.parent', 'notices.notify.new', 'parent', $defaults, feature: 'notices'));
        $types->register(new NotificationType('notices.student', 'notices.notify.new', 'student', $defaults, feature: 'notices'));
        $types->register(new NotificationType('notices.staff', 'notices.notify.new', 'staff', $defaults, feature: 'notices'));
    }
}
