<?php

declare(strict_types=1);

namespace Modules\Surveys\Providers;

use App\Modules\ModuleServiceProvider;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use App\Portal\PortalCards;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Modules\Surveys\Models\Survey;
use Modules\Surveys\Portal\SurveysCard;
use Modules\Surveys\SurveyDesk;

/** Loads Surveys: the "new survey" alert, the portal card and the recycle bin. */
final class SurveysServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'surveys';
    }

    public function boot(): void
    {
        parent::boot();

        $this->app->make(NotificationTypes::class)
            ->register(new NotificationType(SurveyDesk::TOLD_PARENT, 'surveys.notify.kind', 'parent', [Channel::APP, Channel::PUSH], feature: 'surveys'));
        $this->app->make(PortalCards::class)->register('surveys.home', 'surveys', SurveysCard::class, ['parent']);
        $this->app->make(RecycleBin::class)
            ->register(new RecycleType(key: 'survey', model: Survey::class, label: 'recycle.types.survey', managePermission: 'surveys.manage'));
    }
}
