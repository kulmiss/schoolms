<?php

declare(strict_types=1);

namespace App\Providers;

use App\Access\Access;
use App\Access\Catalog;
use App\Access\DefaultRoles;
use App\Access\RoleManager;
use App\Activity\ActivityLog;
use App\Auth\PinLockAlert;
use App\Billing\BillingCheck;
use App\Billing\Usage;
use App\Dashboard\DashboardMemo;
use App\Dashboard\DashboardWidgets;
use App\Dashboard\InsightSources;
use App\Dashboard\InsightsWidget;
use App\Demo\LiveDemo;
use App\Fees\FeeLock;
use App\Fees\NoFeeLock;
use App\Files\PrivateFiles;
use App\Finance\IncomeSources;
use App\Fraud\FraudAlarm;
use App\Fraud\QuietAlarm;
use App\Imports\ImportRegistry;
use App\Invitations\InvitationAccepted;
use App\Models\ActivityEntry;
use App\Models\Branch;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\MembershipRole;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Modules\ModuleInstaller;
use App\Money\MoneyInUse;
use App\Money\NoMoneyInUse;
use App\Notify\Channel;
use App\Notify\NotificationType;
use App\Notify\NotificationTypes;
use App\Notify\Notifier;
use App\Notify\NullNotifier;
use App\Onboarding\OnboardingSteps;
use App\Operations\Checks\BackupCheck;
use App\Operations\Checks\DiskCheck;
use App\Operations\Checks\ErrorsCheck;
use App\Operations\Checks\QueueCheck;
use App\Operations\WatchdogChecks;
use App\Pdf\MpdfRenderer;
use App\Pdf\PdfRenderer;
use App\Platform\Maintenance;
use App\Portal\PortalCards;
use App\RecycleBin\RecycleBin;
use App\RecycleBin\RecycleType;
use App\Reports\ReportCatalog;
use App\Schools\PlanLimits;
use App\Search\SearchRegistry;
use App\Settings\SchoolSettings;
use App\Stats\StatSources;
use App\Tenancy\CurrentSchool;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One school context per request / per queued job.
        $this->app->scoped(CurrentSchool::class);
        $this->app->scoped(Access::class);
        $this->app->scoped(Catalog::class);
        $this->app->scoped(SchoolSettings::class);
        $this->app->scoped(ActivityLog::class);
        // Reads the "all schools" maintenance once per request (D171).
        $this->app->scoped(Maintenance::class);
        $this->app->singleton(SearchRegistry::class);
        $this->app->singleton(OnboardingSteps::class);
        $this->app->singleton(WatchdogChecks::class);
        $this->app->singleton(RecycleBin::class);
        $this->app->singleton(ImportRegistry::class);
        // Modules that bring money in plug into the income vs expenses report (D117).
        $this->app->singleton(IncomeSources::class);
        // Plug-in points: the Fees module (Phase 5) replaces the fee lock; PDFs can change maker.
        $this->app->bindIf(FeeLock::class, NoFeeLock::class);
        $this->app->bindIf(FraudAlarm::class, QuietAlarm::class);
        $this->app->bindIf(PdfRenderer::class, MpdfRenderer::class);
        $this->app->bindIf(MoneyInUse::class, NoMoneyInUse::class);
        // Notifications (Phase 6): modules register their kinds; the Notifications module sends.
        $this->app->singleton(NotificationTypes::class);
        // Parent portal (Phase 6): modules register their cards.
        $this->app->singleton(PortalCards::class);
        // Dashboards (Phase 8): modules register day totals; Stats keeps them in a summary table.
        $this->app->singleton(StatSources::class);
        $this->app->singleton(DashboardWidgets::class);
        $this->app->singleton(DashboardMemo::class);
        $this->app->singleton(InsightSources::class);
        $this->app->singleton(ReportCatalog::class);
        // Billing (Phase 8): modules add their own use counts (Students adds "students").
        $this->app->singleton(Usage::class);
        $this->app->bindIf(Notifier::class, NullNotifier::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        // The live demo never sends real email, SMS or push (D5).
        LiveDemo::silence();

        // Fraud check (D163): many deletions by one person. The Fraud module decides; by default nothing happens.
        ActivityEntry::created(function (ActivityEntry $entry): void {
            if ($entry->actor_user_id !== null && (str_ends_with($entry->action, '.deleted') || str_ends_with($entry->action, '.archived'))) {
                $this->app->make(FraudAlarm::class)->deleted((int) $entry->actor_user_id);
            }
        });

        // Dashboards: the core "Insights" box gathers what the modules notice (D165).
        $this->app->make(DashboardWidgets::class)->register('core.insights', null, InsightsWidget::class);

        // The school hears when a PIN locks (D60).
        $this->app->make(NotificationTypes::class)->register(new NotificationType(PinLockAlert::TYPE, 'notifications.types.pin_locked', 'staff',
            [Channel::APP, Channel::PUSH, Channel::EMAIL], [Channel::APP, Channel::PUSH, Channel::EMAIL]));

        // Billing (D164): reminders and plan-end notes go to the school owner.
        $this->app->make(NotificationTypes::class)->register(new NotificationType(BillingCheck::TYPE, 'notifications.types.billing_reminder', 'staff',
            [Channel::APP, Channel::EMAIL], [Channel::APP, Channel::PUSH, Channel::EMAIL]));
        $this->registerUsage();
        $this->registerOnboarding();
        $this->registerWatchdog();

        // Permissions from the catalog are answered by Access (roles in the current school).
        Gate::before(function (mixed $user, string $ability): ?bool {
            if (! $user instanceof User || ! $this->app->make(Catalog::class)->hasPermission($ability)) {
                return null;
            }

            return $this->app->make(Access::class)->can($user, $ability);
        });

        // Global search: people in the current school (needs members.view).
        $this->app->make(SearchRegistry::class)->register('people', function (User $user, string $query): array {
            if (! $this->app->make(Access::class)->can($user, 'members.view')) {
                return [];
            }

            $like = addcslashes(mb_strtolower($query), '%_\\');

            return array_values(Membership::query()
                ->with('user')
                ->whereHas('user', fn ($q) => $q->where('name', 'like', '%'.$like.'%')->orWhere('username', 'like', $like.'%'))
                ->limit(8)
                ->get()
                ->map(fn (Membership $m): array => [
                    'id' => $m->ulid,
                    'title' => (string) $m->user?->name,
                    'subtitle' => $m->user?->username,
                    'url' => '/members?focus='.$m->ulid,
                ])
                ->all());
        });

        $this->registerRecycleTypes();

        // Every new school gets the 8 prebuilt roles.
        School::created(function (School $school): void {
            $this->app->make(RoleManager::class)->installDefaults($school);
            $this->app->make(ModuleInstaller::class)->install($school, quietly: true);
        });

        // An accepted invitation gives its role.
        Event::listen(InvitationAccepted::class, function (InvitationAccepted $event): void {
            $roles = $this->app->make(RoleManager::class);
            $key = $event->invitation->role_key;
            $role = $key === null ? null : $roles->roleByKey($key);

            if ($role !== null && $role->key !== DefaultRoles::OWNER) {
                $roles->give($event->membership, $role);
            }
        });

        // Email verification links use the public id, never the numeric id.
        VerifyEmail::createUrlUsing(fn (object $user): string => URL::temporarySignedRoute(
            'verification.verify',
            now()->addDays(3),
            ['id' => data_get($user, 'ulid'), 'hash' => sha1((string) data_get($user, 'email'))],
        ));

        // Password reset emails link to the React app page.
        ResetPassword::createUrlUsing(
            fn (object $user, string $token): string => url('/reset-password?token='.urlencode($token)
                .'&email='.urlencode((string) data_get($user, 'email'))),
        );

        // Every queued job remembers the school it was dispatched for...
        Queue::createPayloadUsing(fn (): array => [
            'school_id' => $this->app->make(CurrentSchool::class)->id(),
        ]);

        // ...and runs inside that school again (or with no school at all).
        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            $context = $this->app->make(CurrentSchool::class);
            $context->forget();
            $schoolId = $event->job->payload()['school_id'] ?? null;

            if (is_int($schoolId)) {
                $school = School::query()->find($schoolId);

                if ($school instanceof School) {
                    $context->set($school);
                }
            }
        });
    }

    /**
     * What the core counts against the plan limits: branches, staff and storage.
     */
    /** The watchdog's core checks (brief §9); modules add their own. */
    private function registerWatchdog(): void
    {
        $checks = $this->app->make(WatchdogChecks::class);
        $checks->register('errors', ErrorsCheck::class);
        $checks->register('queue', QueueCheck::class);
        $checks->register('backups', BackupCheck::class);
        $checks->register('disk', DiskCheck::class);
    }

    /** "Getting started" steps of the core (brief §3); modules add their own. */
    private function registerOnboarding(): void
    {
        $steps = $this->app->make(OnboardingSteps::class);
        $steps->register('core.setup', null, null, OnboardingSteps::OWNER, '/setup', 10,
            fn (User $user, Membership $membership, School $school): bool => $school->setup_completed_at !== null);
        $steps->register('core.invite', null, 'members.invite', OnboardingSteps::STAFF, '/members', 30,
            fn (): bool => Membership::query()->count() > 1);
        $steps->register('core.two_factor', null, null, OnboardingSteps::STAFF, '/settings/security', 80,
            fn (User $user): bool => $user->hasTwoFactor());
    }

    private function registerUsage(): void
    {
        $usage = $this->app->make(Usage::class);

        $usage->register('branches', fn (): int => Branch::query()->count());

        $usage->register('staff', function (): int {
            $school = $this->app->make(CurrentSchool::class)->get() ?? abort(403);
            $staffRoles = Role::query()->where(fn ($q) => $q->whereNull('key')->orWhereIn('key', DefaultRoles::STAFF))->select('id');

            return Membership::query()->where('status', Membership::STATUS_ACTIVE)
                ->where(fn ($q) => $q->where('user_id', $school->owner_id)
                    ->orWhereIn('id', MembershipRole::query()->whereIn('role_id', $staffRoles)->select('membership_id')))
                ->count();
        });

        // Whole megabytes, rounded up: 1 byte over a limit is over it.
        $usage->register('storage_mb', fn (): int => intdiv($this->app->make(PrivateFiles::class)->usedBytes() + 1048575, 1048576));
    }

    /**
     * Core things that go to the recycle bin when deleted.
     */
    private function registerRecycleTypes(): void
    {
        $bin = $this->app->make(RecycleBin::class);

        $bin->register(new RecycleType(
            key: 'branch',
            model: Branch::class,
            label: 'recycle.types.branch',
            managePermission: 'branches.manage',
            beforeRestore: function (Model $branch, User $user): void {
                $limits = $this->app->make(PlanLimits::class);
                $school = $this->app->make(CurrentSchool::class)->get() ?? abort(403);

                if (! $limits->canAddBranch($school)) {
                    abort(402, __('Your plan allows :max branches. Ask for an upgrade to add more.', ['max' => (string) $limits->maxBranches($school)]));
                }
            },
        ));

        $bin->register(new RecycleType(
            key: 'role',
            model: Role::class,
            label: 'recycle.types.role',
            managePermission: 'roles.manage',
            beforeRestore: function (Model $role, User $user): void {
                $access = $this->app->make(Access::class);
                $permissions = $role instanceof Role ? $role->permissions : [];

                if (! $access->isOwner($user) && array_diff($permissions, $access->permissions($user)) !== []) {
                    throw new AuthorizationException(__('You cannot give a role with more rights than you have.'));
                }
            },
        ));

        // Cancelled invitations hold contact details: never listed, purged after 30 days.
        $bin->register(new RecycleType(
            key: 'invitation',
            model: Invitation::class,
            label: 'recycle.types.invitation',
            managePermission: 'members.invite',
            listed: false,
        ));
    }
}
