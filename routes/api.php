<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Auth\AccountController;
use App\Http\Controllers\Api\V1\Auth\InvitationController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Auth\SignupController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorController;
use App\Http\Controllers\Api\V1\Auth\ViewAsEndController;
use App\Http\Controllers\Api\V1\Platform\AuditController;
use App\Http\Controllers\Api\V1\Platform\BillingController as PlatformBillingController;
use App\Http\Controllers\Api\V1\Platform\ClosureController;
use App\Http\Controllers\Api\V1\Platform\FeatureController;
use App\Http\Controllers\Api\V1\Platform\FeedbackController;
use App\Http\Controllers\Api\V1\Platform\MaintenanceController;
use App\Http\Controllers\Api\V1\Platform\OverviewController;
use App\Http\Controllers\Api\V1\Platform\PlanController;
use App\Http\Controllers\Api\V1\Platform\PlatformChartsController;
use App\Http\Controllers\Api\V1\Platform\SchoolController as PlatformSchoolController;
use App\Http\Controllers\Api\V1\Platform\StaffController;
use App\Http\Controllers\Api\V1\Platform\ViewAsController;
use App\Http\Controllers\Api\V1\Platform\WhatsNewController;
use App\Http\Controllers\Api\V1\School\ActivityController;
use App\Http\Controllers\Api\V1\School\BillingController;
use App\Http\Controllers\Api\V1\School\BranchController;
use App\Http\Controllers\Api\V1\School\ClosureController as SchoolClosureController;
use App\Http\Controllers\Api\V1\School\DashboardController;
use App\Http\Controllers\Api\V1\School\FeedbackController as SchoolFeedbackController;
use App\Http\Controllers\Api\V1\School\InvitationAdminController;
use App\Http\Controllers\Api\V1\School\MemberController;
use App\Http\Controllers\Api\V1\School\OnboardingController;
use App\Http\Controllers\Api\V1\School\RecycleBinController;
use App\Http\Controllers\Api\V1\School\ReportController;
use App\Http\Controllers\Api\V1\School\RoleController;
use App\Http\Controllers\Api\V1\School\SchoolController;
use App\Http\Controllers\Api\V1\School\SchoolLogoController;
use App\Http\Controllers\Api\V1\School\SearchController;
use App\Http\Controllers\Api\V1\School\WhatsNewController as SchoolWhatsNewController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/ping', fn (): array => ['ok' => true])->name('ping');

    // Signing in. The per-IP limit is high on purpose: a whole class signs in from one school network.
    // Wrong passwords/PINs are limited per account in SessionController.
    Route::middleware(['throttle:300,1', 'session.required'])->prefix('auth')->group(function (): void {
        Route::post('/login', [SessionController::class, 'login'])->name('auth.login');
        Route::post('/pin-login', [SessionController::class, 'pinLogin'])->name('auth.pin');
        Route::post('/two-factor-challenge', [SessionController::class, 'twoFactorChallenge'])->name('auth.two-factor');
        Route::post('/forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:5,1')->name('auth.forgot');
        Route::post('/reset-password', [PasswordController::class, 'reset'])->middleware('throttle:10,1')->name('auth.reset');
    });

    Route::get('/auth/session', [SessionController::class, 'session'])->middleware(['school', 'staff.security:idle'])->name('auth.session');

    // A school signs itself up (guest or signed-in person without a school of their own).
    Route::post('/signup', [SignupController::class, 'store'])->middleware(['throttle:10,60', 'session.required'])->name('signup');

    // Invitations work for guests and signed-in people.
    Route::middleware('throttle:20,1')->group(function (): void {
        Route::get('/invitations/{tokenOrCode}', [InvitationController::class, 'show'])->name('invitations.show');
        Route::post('/invitations/accept', [InvitationController::class, 'accept'])->middleware('session.required')->name('invitations.accept');
    });

    // Signed in: my account (never blocked by "2-step required", so people can turn it on).
    Route::middleware(['auth:sanctum', 'school', 'staff.security:idle'])->group(function (): void {
        Route::get('/auth/me', [SessionController::class, 'me'])->name('auth.me');
        Route::post('/auth/school', [SessionController::class, 'selectSchool'])->name('auth.school');
        Route::post('/auth/logout', [SessionController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/view-as/end', ViewAsEndController::class)->name('auth.view-as.end');
        Route::post('/auth/logout-everywhere', [SessionController::class, 'logoutEverywhere'])->name('auth.logout-everywhere');
        Route::get('/auth/login-history', [AccountController::class, 'loginHistory'])->name('auth.history');
        Route::post('/auth/password', [PasswordController::class, 'change'])->middleware('throttle:10,1')->name('auth.password');
        Route::post('/auth/email/resend', [VerifyEmailController::class, 'resend'])->middleware('throttle:3,10')->name('auth.email.resend');
        Route::get('/usernames/check', [AccountController::class, 'checkUsername'])->middleware('throttle:60,1')->name('usernames.check');

        Route::post('/auth/two-factor', [TwoFactorController::class, 'start'])->name('two-factor.start');
        Route::post('/auth/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
        Route::post('/auth/two-factor/recovery-codes', [TwoFactorController::class, 'newRecoveryCodes'])->name('two-factor.recovery');
        Route::delete('/auth/two-factor', [TwoFactorController::class, 'disable'])->middleware('throttle:10,1')->name('two-factor.disable');
    });

    // Signed in: school data (needs a chosen school + a permission; staff may need 2-step).
    Route::middleware(['auth:sanctum', 'school', 'school.active', 'staff.security:idle', 'staff.security:two-factor'])->group(function (): void {
        Route::get('/search', SearchController::class)->middleware('throttle:120,1')->name('search');
        Route::get('/dashboard', DashboardController::class)->middleware('throttle:120,1')->name('dashboard');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/{key}', [ReportController::class, 'show'])->middleware('throttle:60,1')->name('reports.show');
        Route::get('/reports/{key}/download', [ReportController::class, 'download'])->middleware('throttle:30,1')->name('reports.download');

        // Super Admin tools seen from the school (brief): What's new, feedback, closure request.
        Route::get('/whats-new', [SchoolWhatsNewController::class, 'index'])->name('whats-new.index');
        Route::post('/whats-new/seen', [SchoolWhatsNewController::class, 'seen'])->name('whats-new.seen');
        Route::get('/onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
        Route::post('/onboarding', [OnboardingController::class, 'update'])->name('onboarding.update');
        Route::post('/feedback', [SchoolFeedbackController::class, 'store'])->middleware('throttle:10,60')->name('feedback.store');
        Route::get('/closure', [SchoolClosureController::class, 'show'])->name('closure.show');
        Route::post('/closure', [SchoolClosureController::class, 'store'])->middleware('throttle:5,60')->name('closure.store');
        Route::delete('/closure', [SchoolClosureController::class, 'withdraw'])->name('closure.withdraw');

        // Plan & billing (owner only). Still open when the school is read-only (EnsureSchoolActive).
        Route::get('/billing', [BillingController::class, 'show'])->name('billing.show');
        Route::get('/billing/invoices/{invoice}/pdf', [BillingController::class, 'pdf'])->middleware('throttle:30,1')->name('billing.pdf');
        Route::post('/billing/upgrade-requests', [BillingController::class, 'requestUpgrade'])->middleware('throttle:10,60')->name('billing.upgrade');

        Route::get('/school', [SchoolController::class, 'show'])->middleware('can:school.settings.manage')->name('school.show');
        Route::patch('/school', [SchoolController::class, 'update'])->middleware('can:school.settings.manage')->name('school.update');
        Route::patch('/school/settings', [SchoolController::class, 'updateSettings'])->middleware('can:school.settings.manage')->name('school.settings');
        Route::get('/school/logo', [SchoolLogoController::class, 'show'])->name('school.logo.show');
        Route::post('/school/logo', [SchoolLogoController::class, 'store'])->middleware(['can:school.settings.manage', 'throttle:20,1'])->name('school.logo.store');
        Route::delete('/school/logo', [SchoolLogoController::class, 'destroy'])->middleware('can:school.settings.manage')->name('school.logo.destroy');
        Route::post('/school/setup/complete', [SchoolController::class, 'completeSetup'])->middleware('can:school.settings.manage')->name('school.setup.complete');

        Route::get('/branches', [BranchController::class, 'index'])->middleware('can:branches.manage')->name('branches.index');
        Route::post('/branches', [BranchController::class, 'store'])->middleware('can:branches.manage')->name('branches.store');
        Route::put('/branches/{branch}', [BranchController::class, 'update'])->middleware('can:branches.manage')->name('branches.update');
        Route::delete('/branches/{branch}', [BranchController::class, 'destroy'])->middleware('can:branches.manage')->name('branches.destroy');

        Route::get('/access/catalog', [RoleController::class, 'catalog'])->middleware('can:roles.manage')->name('access.catalog');
        Route::get('/roles', [RoleController::class, 'index'])->middleware('can:roles.manage')->name('roles.index');
        Route::post('/roles', [RoleController::class, 'store'])->middleware('can:roles.manage')->name('roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('can:roles.manage')->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('can:roles.manage')->name('roles.destroy');

        Route::get('/members', [MemberController::class, 'index'])->middleware('can:members.view')->name('members.index');
        Route::patch('/members/{membership}/status', [MemberController::class, 'updateStatus'])->middleware('can:members.manage')->name('members.status');
        Route::put('/members/{membership}/roles', [MemberController::class, 'setRoles'])->middleware('can:members.manage')->name('members.roles');
        Route::post('/members/{membership}/unlock-pin', [MemberController::class, 'unlockPin'])->middleware('can:members.unlock_pin')->name('members.unlock-pin');

        Route::get('/activity', [ActivityController::class, 'index'])->middleware('can:activity.view')->name('activity.index');
        Route::post('/activity/verify', [ActivityController::class, 'verify'])->middleware(['can:activity.view', 'throttle:6,1,activity-verify'])->name('activity.verify');

        Route::get('/recycle-bin', [RecycleBinController::class, 'types'])->middleware('can:recycle.view')->name('recycle.types');
        Route::get('/recycle-bin/{type}', [RecycleBinController::class, 'index'])->middleware('can:recycle.view')->name('recycle.index');
        Route::post('/recycle-bin/{type}/{id}/restore', [RecycleBinController::class, 'restore'])->middleware('can:recycle.view')->name('recycle.restore');
        Route::delete('/recycle-bin/{type}/{id}', [RecycleBinController::class, 'destroy'])->middleware('can:recycle.view')->name('recycle.destroy');

        Route::get('/invitations', [InvitationAdminController::class, 'index'])->middleware('can:members.invite')->name('invitations.index');
        Route::post('/invitations', [InvitationAdminController::class, 'store'])->middleware('can:members.invite')->name('invitations.store');
        Route::delete('/invitations/{invitation}', [InvitationAdminController::class, 'destroy'])->middleware('can:members.invite')->name('invitations.destroy');
    });
    // Super Admin (SchoolMS staff). No school context: these routes work across schools.
    Route::middleware(['auth:sanctum', 'throttle:120,1'])->prefix('platform')->name('platform.')->group(function (): void {
        Route::get('/overview', OverviewController::class)->middleware('platform:overview')->name('overview');
        Route::get('/overview/charts', PlatformChartsController::class)->middleware('platform:overview')->name('overview.charts');

        Route::get('/schools', [PlatformSchoolController::class, 'index'])->middleware('platform:schools.view')->name('schools.index');
        Route::get('/schools/{school}', [PlatformSchoolController::class, 'show'])->middleware('platform:schools.view')->name('schools.show');
        Route::patch('/schools/{school}', [PlatformSchoolController::class, 'update'])->middleware('platform:schools.view')->name('schools.update');
        Route::put('/schools/{school}/features', [PlatformSchoolController::class, 'setFeature'])->middleware('platform:features.manage')->name('schools.features');

        Route::get('/plans', [PlanController::class, 'index'])->middleware('platform:plans.manage')->name('plans.index');
        Route::patch('/plans/{plan:key}', [PlanController::class, 'update'])->middleware('platform:plans.manage')->name('plans.update');

        Route::get('/features', [FeatureController::class, 'index'])->middleware('platform:features.manage')->name('features.index');
        Route::put('/features', [FeatureController::class, 'update'])->middleware('platform:features.manage')->name('features.update');

        Route::get('/billing/invoices', [PlatformBillingController::class, 'invoices'])->middleware('platform:billing.manage')->name('billing.invoices');
        Route::get('/billing/invoices/{invoice}/pdf', [PlatformBillingController::class, 'pdf'])->middleware('platform:billing.manage')->name('billing.pdf');
        Route::post('/billing/invoices/{invoice}/paid', [PlatformBillingController::class, 'markPaid'])->middleware('platform:billing.manage')->name('billing.paid');
        Route::post('/billing/invoices/{invoice}/void', [PlatformBillingController::class, 'void'])->middleware('platform:billing.manage')->name('billing.void');
        Route::get('/billing/requests', [PlatformBillingController::class, 'requests'])->middleware('platform:billing.manage')->name('billing.requests');
        Route::post('/billing/requests/{upgradeRequest}', [PlatformBillingController::class, 'answerRequest'])->middleware('platform:billing.manage')->name('billing.requests.answer');
        Route::get('/billing/settings', [PlatformBillingController::class, 'settings'])->middleware('platform:plans.manage')->name('billing.settings');
        Route::put('/billing/settings', [PlatformBillingController::class, 'updateSettings'])->middleware('platform:plans.manage')->name('billing.settings.update');
        Route::put('/billing/regions', [PlatformBillingController::class, 'setRegion'])->middleware('platform:plans.manage')->name('billing.regions');
        Route::get('/schools/{school}/billing', [PlatformBillingController::class, 'school'])->middleware('platform:billing.manage')->name('schools.billing');
        Route::post('/schools/{school}/billing/quote', [PlatformBillingController::class, 'quote'])->middleware('platform:billing.manage')->name('schools.billing.quote');
        Route::post('/schools/{school}/billing/activate', [PlatformBillingController::class, 'activate'])->middleware('platform:billing.manage')->name('schools.billing.activate');

        // Super Admin tools (brief, D170, D171).
        Route::get('/maintenance', [MaintenanceController::class, 'show'])->middleware('platform:maintenance.manage')->name('maintenance.show');
        Route::put('/maintenance', [MaintenanceController::class, 'updateAll'])->middleware('platform:maintenance.manage')->name('maintenance.update');
        Route::put('/schools/{school}/maintenance', [MaintenanceController::class, 'updateSchool'])->middleware('platform:maintenance.manage')->name('schools.maintenance');
        Route::get('/whats-new', [WhatsNewController::class, 'index'])->middleware('platform:posts.manage')->name('whats-new.index');
        Route::post('/whats-new', [WhatsNewController::class, 'store'])->middleware('platform:posts.manage')->name('whats-new.store');
        Route::put('/whats-new/{post}', [WhatsNewController::class, 'update'])->middleware('platform:posts.manage')->name('whats-new.update');
        Route::delete('/whats-new/{post}', [WhatsNewController::class, 'destroy'])->middleware('platform:posts.manage')->name('whats-new.destroy');
        Route::get('/feedback', [FeedbackController::class, 'index'])->middleware('platform:feedback.view')->name('feedback.index');
        Route::patch('/feedback/{feedback}', [FeedbackController::class, 'update'])->middleware('platform:feedback.view')->name('feedback.update');
        Route::get('/feedback/{feedback}/screenshot', [FeedbackController::class, 'screenshot'])->middleware('platform:feedback.view')->name('feedback.screenshot');
        Route::get('/closures', [ClosureController::class, 'index'])->middleware('platform:schools.status')->name('closures.index');
        Route::post('/closures/{closure}', [ClosureController::class, 'answer'])->middleware('platform:schools.status')->name('closures.answer');
        Route::put('/schools/{school}/retention', [ClosureController::class, 'retention'])->middleware('platform:schools.status')->name('schools.retention');

        // Helpers and "log in as" (owner only, D162).
        Route::get('/staff', [StaffController::class, 'index'])->middleware('platform:staff.manage')->name('staff.index');
        Route::post('/staff', [StaffController::class, 'store'])->middleware(['platform:staff.manage', 'throttle:20,60'])->name('staff.store');
        Route::patch('/staff/{user}', [StaffController::class, 'update'])->middleware('platform:staff.manage')->name('staff.update');
        Route::delete('/staff/{user}', [StaffController::class, 'destroy'])->middleware('platform:staff.manage')->name('staff.destroy');
        Route::get('/schools/{school}/members', [ViewAsController::class, 'members'])->middleware('platform:view_as')->name('schools.members');
        Route::post('/schools/{school}/view-as', [ViewAsController::class, 'start'])->middleware(['platform:view_as', 'throttle:20,60'])->name('schools.view-as');

        Route::get('/audit', [AuditController::class, 'index'])->middleware('platform:audit.view')->name('audit.index');
        Route::post('/audit/verify', [AuditController::class, 'verify'])->middleware(['platform:audit.view', 'throttle:6,1,audit-verify'])->name('audit.verify');
    });
});
