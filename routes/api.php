<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Auth\AccountController;
use App\Http\Controllers\Api\V1\Auth\InvitationController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorController;
use App\Http\Controllers\Api\V1\School\InvitationAdminController;
use App\Http\Controllers\Api\V1\School\MemberController;
use App\Http\Controllers\Api\V1\School\RoleController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/ping', fn (): array => ['ok' => true])->name('ping');

    // Signing in. The per-IP limit is high on purpose: a whole class signs in from one school network.
    // Wrong passwords/PINs are limited per account in SessionController.
    Route::middleware('throttle:300,1')->prefix('auth')->group(function (): void {
        Route::post('/login', [SessionController::class, 'login'])->name('auth.login');
        Route::post('/pin-login', [SessionController::class, 'pinLogin'])->name('auth.pin');
        Route::post('/two-factor-challenge', [SessionController::class, 'twoFactorChallenge'])->name('auth.two-factor');
        Route::post('/forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:5,1')->name('auth.forgot');
        Route::post('/reset-password', [PasswordController::class, 'reset'])->name('auth.reset');
    });

    // Invitations work for guests and signed-in people.
    Route::middleware('throttle:20,1')->group(function (): void {
        Route::get('/invitations/{tokenOrCode}', [InvitationController::class, 'show'])->name('invitations.show');
        Route::post('/invitations/accept', [InvitationController::class, 'accept'])->name('invitations.accept');
    });

    // Signed in.
    Route::middleware(['auth:sanctum', 'school'])->group(function (): void {
        Route::get('/auth/me', [SessionController::class, 'me'])->name('auth.me');
        Route::post('/auth/school', [SessionController::class, 'selectSchool'])->name('auth.school');
        Route::post('/auth/logout', [SessionController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/logout-everywhere', [SessionController::class, 'logoutEverywhere'])->name('auth.logout-everywhere');
        Route::get('/auth/login-history', [AccountController::class, 'loginHistory'])->name('auth.history');
        Route::post('/auth/password', [PasswordController::class, 'change'])->name('auth.password');
        Route::get('/usernames/check', [AccountController::class, 'checkUsername'])->middleware('throttle:60,1')->name('usernames.check');

        Route::post('/auth/two-factor', [TwoFactorController::class, 'start'])->name('two-factor.start');
        Route::post('/auth/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
        Route::post('/auth/two-factor/recovery-codes', [TwoFactorController::class, 'newRecoveryCodes'])->name('two-factor.recovery');
        Route::delete('/auth/two-factor', [TwoFactorController::class, 'disable'])->name('two-factor.disable');

        // School administration (needs a chosen school + a permission).
        Route::get('/access/catalog', [RoleController::class, 'catalog'])->middleware('can:roles.manage')->name('access.catalog');
        Route::get('/roles', [RoleController::class, 'index'])->middleware('can:roles.manage')->name('roles.index');
        Route::post('/roles', [RoleController::class, 'store'])->middleware('can:roles.manage')->name('roles.store');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->middleware('can:roles.manage')->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->middleware('can:roles.manage')->name('roles.destroy');

        Route::get('/members', [MemberController::class, 'index'])->middleware('can:members.view')->name('members.index');
        Route::patch('/members/{membership}/status', [MemberController::class, 'updateStatus'])->middleware('can:members.manage')->name('members.status');
        Route::put('/members/{membership}/roles', [MemberController::class, 'setRoles'])->middleware('can:members.manage')->name('members.roles');
        Route::post('/members/{membership}/unlock-pin', [MemberController::class, 'unlockPin'])->middleware('can:members.unlock_pin')->name('members.unlock-pin');

        Route::get('/invitations', [InvitationAdminController::class, 'index'])->middleware('can:members.invite')->name('invitations.index');
        Route::post('/invitations', [InvitationAdminController::class, 'store'])->middleware('can:members.invite')->name('invitations.store');
        Route::delete('/invitations/{invitation}', [InvitationAdminController::class, 'destroy'])->middleware('can:members.invite')->name('invitations.destroy');
    });
});
