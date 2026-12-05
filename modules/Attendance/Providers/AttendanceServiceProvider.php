<?php

declare(strict_types=1);

namespace Modules\Attendance\Providers;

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
use App\Reports\ReportCatalog;
use App\Stats\StatSources;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Attendance\Console\SendAttendanceAlerts;
use Modules\Attendance\Dashboard\ClassesWidget;
use Modules\Attendance\Dashboard\LowAttendanceInsights;
use Modules\Attendance\Dashboard\TodayWidget;
use Modules\Attendance\Dashboard\TrendWidget;
use Modules\Attendance\Models\AttendanceSession;
use Modules\Attendance\Portal\AttendanceCard;
use Modules\Attendance\Reports\ClassAttendanceReport;
use Modules\Attendance\Stats\AttendanceStats;

final class AttendanceServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'attendance';
    }

    public function boot(): void
    {
        parent::boot();
        $this->app->make(OnboardingSteps::class)->register('attendance.take', 'attendance', 'attendance.take', OnboardingSteps::STAFF, '/today', 50,
            fn (User $user, Membership $membership): bool => AttendanceSession::query()->where('taken_by', $membership->id)->exists());
        $this->app->make(ReportCatalog::class)->register('attendance.classes', ClassAttendanceReport::class);
        $this->app->make(PortalCards::class)->register('attendance.child', 'attendance', AttendanceCard::class, ['parent', 'student']);
        $this->app->make(StatSources::class)->register(AttendanceStats::class);
        $widgets = $this->app->make(DashboardWidgets::class);
        $widgets->register('attendance.today', 'attendance', TodayWidget::class);
        $widgets->register('attendance.trend', 'attendance', TrendWidget::class);
        $widgets->register('attendance.classes', 'attendance', ClassesWidget::class);
        $this->app->make(InsightSources::class)->register('attendance.low', 'attendance', LowAttendanceInsights::class);

        // Parents hear when their child is absent (SMS too, when the school turns SMS on) or late (D73).
        $types = $this->app->make(NotificationTypes::class);
        $types->register(new NotificationType('attendance.absent', 'attendance.notify.absent', 'parent',
            [Channel::APP, Channel::PUSH, Channel::EMAIL, Channel::SMS]));
        $types->register(new NotificationType('attendance.late', 'attendance.notify.late', 'parent', [Channel::APP, Channel::PUSH]));

        if ($this->app->runningInConsole()) {
            $this->commands([SendAttendanceAlerts::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('attendance:send-alerts')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
        });
    }
}
