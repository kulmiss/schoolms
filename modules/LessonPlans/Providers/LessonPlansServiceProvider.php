<?php

declare(strict_types=1);

namespace Modules\LessonPlans\Providers;

use App\Modules\ModuleServiceProvider;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Modules\LessonPlans\Models\LessonPlan;
use Modules\LessonPlans\PlanBook;

/** Loads Lesson plans: alerts both ways and the recycle bin. */
final class LessonPlansServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'lessonplans';
    }

    public function boot(): void
    {
        parent::boot();

        $types = $this->app->make(NotificationTypes::class);
        $types->register(new NotificationType(PlanBook::SUBMITTED, 'lessonplans.notify.submittedKind', 'staff', [Channel::APP, Channel::PUSH], feature: 'lessonplans'));
        $types->register(new NotificationType(PlanBook::REVIEWED, 'lessonplans.notify.reviewedKind', 'staff', [Channel::APP, Channel::PUSH], feature: 'lessonplans'));
        $this->app->make(RecycleBin::class)
            ->register(new RecycleType(key: 'lesson_plan', model: LessonPlan::class, label: 'recycle.types.lesson_plan', managePermission: 'lessonplans.review'));
    }
}
