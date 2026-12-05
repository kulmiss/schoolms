<?php

declare(strict_types=1);

namespace Modules\Fees\Providers;

use App\Dashboard\DashboardWidgets;
use App\Fees\FeeLock;
use App\Finance\IncomeSources;
use App\Imports\ImportRegistry;
use App\Modules\ModuleServiceProvider;
use App\Money\MoneyInUse;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use App\Onboarding\OnboardingSteps;
use App\Portal\PortalCards;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use App\Reports\ReportCatalog;
use App\Stats\StatSources;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Fees\Charges;
use Modules\Fees\Console\AddLateFees;
use Modules\Fees\Console\SendFeeReminders;
use Modules\Fees\Dashboard\ClassesWidget;
use Modules\Fees\Dashboard\MoneyWidget;
use Modules\Fees\Dashboard\MonthsWidget;
use Modules\Fees\DiscountEngine;
use Modules\Fees\FeeNotices;
use Modules\Fees\FeesFeeLock;
use Modules\Fees\FeesIncome;
use Modules\Fees\FeesMoneyInUse;
use Modules\Fees\Imports\OpeningBalanceImporter;
use Modules\Fees\Models\FeeStructure;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Portal\FeesCard;
use Modules\Fees\Reports\CollectionReport;
use Modules\Fees\Reports\DebtorsReport;
use Modules\Fees\Stats\FeesStats;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/** Loads the Fees module: migrations, texts, routes, and its plug-ins into the core. */
final class FeesServiceProvider extends ModuleServiceProvider
{
    protected function moduleKey(): string
    {
        return 'fees';
    }

    public function register(): void
    {
        parent::register();
        // Once fees exist, the school's currency is fixed (core plug-in point).
        $this->app->bind(MoneyInUse::class, FeesMoneyInUse::class);
        // Results are held while fees are overdue, when the school turns the lock on (D97, D108).
        $this->app->bind(FeeLock::class, FeesFeeLock::class);
    }

    public function boot(): void
    {
        parent::boot();
        $this->app->make(OnboardingSteps::class)->register('fees.setup', 'fees', 'fees.manage', OnboardingSteps::STAFF, '/fees', 40,
            fn (): bool => FeeStructure::query()->exists());
        $reports = $this->app->make(ReportCatalog::class);
        $reports->register('fees.debtors', DebtorsReport::class);
        $reports->register('fees.collection', CollectionReport::class);
        $this->app->make(StatSources::class)->register(FeesStats::class);
        $widgets = $this->app->make(DashboardWidgets::class);
        $widgets->register('fees.money', 'fees', MoneyWidget::class);
        $widgets->register('fees.months', 'fees', MonthsWidget::class);
        $widgets->register('fees.classes', 'fees', ClassesWidget::class);
        $this->app->make(PortalCards::class)->register('fees.child', 'fees', FeesCard::class);
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'fees');
        $this->commands([AddLateFees::class, SendFeeReminders::class]);
        // Parents hear about receipts and fee reminders (D96, D113).
        $types = $this->app->make(NotificationTypes::class);
        $types->register(new NotificationType(FeeNotices::RECEIPT, 'fees.notify.receipt', 'parent', [Channel::APP, Channel::PUSH, Channel::EMAIL],
            feature: 'fees'));
        $types->register(new NotificationType(FeeNotices::REMINDER, 'fees.notify.reminder', 'parent',
            [Channel::APP, Channel::PUSH, Channel::EMAIL, Channel::SMS], feature: 'fees'));
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            // Hourly: every school passes midnight in its own time zone.
            $schedule->command('fees:late-fees')->hourly()->withoutOverlapping()->onOneServer();
            // Hourly too: each school gets its reminders once, in its own morning.
            $schedule->command('fees:send-reminders')->hourly()->withoutOverlapping()->onOneServer();
        });

        $this->app->make(RecycleBin::class)
            ->register(new RecycleType(key: 'fee_type', model: FeeType::class, label: 'recycle.types.fee_type', managePermission: 'fees.manage'));
        $this->app->make(ImportRegistry::class)->register('opening_balances', OpeningBalanceImporter::class, 60);
        // Fees in the income vs expenses report (D117).
        $this->app->make(IncomeSources::class)->register('fees', FeesIncome::class);

        // A student placed in a class gets the fees of its plan (only instalments not yet due, D94).
        Enrollment::created(function (Enrollment $enrollment): void {
            app(Charges::class)->forEnrollment($enrollment);
        });

        // Brothers and sisters change places when a child leaves, joins a family or gets a birth date (D104).
        Student::updated(function (Student $student): void {
            if ($student->wasChanged(['status', 'family_id', 'date_of_birth'])) {
                app(DiscountEngine::class)->familyChanged($student, $student->getOriginal('family_id'));
            }
        });
    }
}
