<?php

declare(strict_types=1);

namespace Modules\Quizzes\Providers;

use App\Modules\ModuleServiceProvider;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use App\Portal\PortalCards;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use Modules\Quizzes\Models\Quiz;
use Modules\Quizzes\Models\QuizQuestion;
use Modules\Quizzes\Portal\QuizzesCard;
use Modules\Quizzes\QuizDesk;

/** Loads Quizzes: the "quiz set" alerts, the portal card and the recycle bin. */
final class QuizzesServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'quizzes';
    }

    public function boot(): void
    {
        parent::boot();

        $types = $this->app->make(NotificationTypes::class);
        $types->register(new NotificationType(QuizDesk::SET_PARENT, 'quizzes.notify.setKind', 'parent', [Channel::APP, Channel::PUSH], feature: 'quizzes'));
        $types->register(new NotificationType(QuizDesk::SET_STUDENT, 'quizzes.notify.setKind', 'student', [Channel::APP, Channel::PUSH], feature: 'quizzes'));

        $this->app->make(PortalCards::class)->register('quizzes.child', 'quizzes', QuizzesCard::class, ['parent', 'student']);
        $bin = $this->app->make(RecycleBin::class);
        $bin->register(new RecycleType(key: 'quiz', model: Quiz::class, label: 'recycle.types.quiz', managePermission: 'quizzes.manage'));
        $bin->register(new RecycleType(key: 'quiz_question', model: QuizQuestion::class, label: 'recycle.types.quiz_question', managePermission: 'quizzes.manage'));
    }
}
