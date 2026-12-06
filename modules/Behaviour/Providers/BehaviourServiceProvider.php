<?php

declare(strict_types=1);

namespace Modules\Behaviour\Providers;

use App\Modules\ModuleServiceProvider;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use App\Portal\PortalCards;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Modules\Behaviour\BehaviourBook;
use Modules\Behaviour\Models\BehaviourRecord;
use Modules\Behaviour\Portal\BehaviourCard;

/** Loads Behaviour: the parent alert, the portal card and the recycle bin. */
final class BehaviourServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'behaviour';
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(NotificationTypes::class)
            ->register(new NotificationType(BehaviourBook::TOLD_PARENT, 'behaviour.notify.kind', 'parent', [Channel::APP, Channel::PUSH], feature: 'behaviour'));
        $this->app->make(PortalCards::class)->register('behaviour.child', 'behaviour', BehaviourCard::class, ['parent', 'student']);
        $this->app->make(RecycleBin::class)
            ->register(new RecycleType(key: 'behaviour', model: BehaviourRecord::class, label: 'recycle.types.behaviour', managePermission: 'behaviour.manage'));
    }
}
