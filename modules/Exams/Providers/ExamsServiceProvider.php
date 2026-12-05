<?php

declare(strict_types=1);

namespace Modules\Exams\Providers;

use App\Dashboard\DashboardWidgets;
use App\Dashboard\InsightSources;
use App\Models\Membership;
use App\Models\User;
use App\Modules\ModuleServiceProvider;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use App\Onboarding\OnboardingSteps;
use App\Portal\PortalCards;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use App\Reports\ReportCatalog;
use Modules\Exams\Dashboard\DroppingInsights;
use Modules\Exams\Dashboard\ResultsWidget;
use Modules\Exams\Dashboard\SubjectsWidget;
use Modules\Exams\Dashboard\TeachersWidget;
use Modules\Exams\ExamNotices;
use Modules\Exams\Models\Exam;
use Modules\Exams\Models\MarkSheet;
use Modules\Exams\Portal\ResultsCard;
use Modules\Exams\Reports\ResultsReport;

/** Loads the Exams module: migrations, texts and routes (see docs/modules.md). */
final class ExamsServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'exams';
    }

    public function boot(): void
    {
        parent::boot();
        $this->app->make(OnboardingSteps::class)->register('exams.marks', 'exams', 'exams.enter', OnboardingSteps::STAFF, '/exams', 60,
            fn (User $user, Membership $membership): bool => MarkSheet::query()->where('updated_by', $membership->id)->exists());
        $this->app->make(ReportCatalog::class)->register('exams.results', ResultsReport::class);
        $this->app->make(PortalCards::class)->register('exams.child', 'exams', ResultsCard::class, ['parent', 'student']);
        $widgets = $this->app->make(DashboardWidgets::class);
        $widgets->register('exams.results', 'exams', ResultsWidget::class);
        $widgets->register('exams.subjects', 'exams', SubjectsWidget::class);
        $widgets->register('exams.teachers', 'exams', TeachersWidget::class);
        $this->app->make(InsightSources::class)->register('exams.dropping', 'exams', DroppingInsights::class);
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'exams');

        $this->app->make(RecycleBin::class)
            ->register(new RecycleType(key: 'exam', model: Exam::class, label: 'recycle.types.exam', managePermission: 'exams.manage'));

        // Parents hear when results and report cards of their children are published.
        $types = $this->app->make(NotificationTypes::class);
        $types->register(new NotificationType(ExamNotices::RESULTS, 'exams.notify.results', 'parent', [Channel::APP, Channel::PUSH, Channel::EMAIL],
            feature: 'exams'));
        $types->register(new NotificationType(ExamNotices::REPORT_CARD, 'exams.notify.report_card', 'parent', [Channel::APP, Channel::PUSH, Channel::EMAIL],
            feature: 'exams'));
    }
}
