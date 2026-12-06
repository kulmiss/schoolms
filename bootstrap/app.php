<?php

declare(strict_types=1);

use App\Http\Middleware\EnforceStaffSecurity;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsurePlatformStaff;
use App\Http\Middleware\EnsureSchoolActive;
use App\Http\Middleware\LiveDemoGuard;
use App\Http\Middleware\RequireSession;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetSchoolContext;
use App\Http\Middleware\ThrottlePerRoute;
use App\Http\Middleware\ViewAs;
use App\Operations\ErrorCounter;
use App\Tenancy\MissingSchoolContext;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Session\Middleware\AuthenticatesSessions;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        // Behind Cloudflare / nginx (TRUSTED_PROXIES=* or a list): real visitor IPs (rate limits) and HTTPS.
        $proxies = (string) env('TRUSTED_PROXIES', '');
        if ($proxies !== '') {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
        // Safety headers on every answer (Phase 9 security review).
        $middleware->append(SecurityHeaders::class);
        $middleware->api(append: [ViewAs::class, LiveDemoGuard::class]);
        // There is no server "login" page (the app shows /sign-in). The API answers a
        // signed-out call with 401; other pages send the person to the sign-in screen.
        $middleware->redirectGuestsTo(fn (Request $request): ?string => $request->is('api/*') || $request->expectsJson() ? null : '/sign-in');
        // Permission checks run BEFORE loading records from the URL, so a person without
        // the right gets 403 and never learns whether a record exists.
        // Order: session -> sign-in -> school -> module ON/OFF -> permission -> load records from the URL.
        $middleware->priority([
            EnsureFrontendRequestsAreStateful::class,
            HandlePrecognitiveRequests::class,
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            // "Log in as" (D162) swaps the user before anyone reads it.
            ViewAs::class,
            AuthenticatesRequests::class,
            ThrottleRequests::class,
            ThrottleRequestsWithRedis::class,
            AuthenticatesSessions::class,
            SetSchoolContext::class,
            EnsureSchoolActive::class,
            EnforceStaffSecurity::class,
            EnsurePlatformStaff::class,
            EnsureFeatureEnabled::class,
            Authorize::class,
            SubstituteBindings::class,
        ]);
        $middleware->alias([
            // Each limited route keeps its own count (Laravel's unnamed limits share one).
            'throttle' => ThrottlePerRoute::class,
            'school' => SetSchoolContext::class,
            'feature' => EnsureFeatureEnabled::class,
            'staff.security' => EnforceStaffSecurity::class,
            'session.required' => RequireSession::class,
            'school.active' => EnsureSchoolActive::class,
            'platform' => EnsurePlatformStaff::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The watchdog counts reported errors (Phase 9); normal logging goes on as before.
        $exceptions->report(function (Throwable $e): void {
            ErrorCounter::bump();
        });
        // School data asked for before a school was chosen: a client mistake, not a server error.
        $exceptions->render(fn (MissingSchoolContext $e, Request $request) => $request->expectsJson() || $request->is('api/*')
            ? response()->json(['message' => __('Please choose a school first.')], 403)
            : null);
        $exceptions->dontReport(MissingSchoolContext::class);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
