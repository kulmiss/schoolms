<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Demo\LiveDemo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On the live demo (D5), changes that would lock other visitors out of the shared demo
 * accounts are refused: passwords, 2-step sign-in, suspending people, roles of people, and
 * the "staff must use 2-step sign-in" setting. Sign-up and SMS/WhatsApp provider keys are
 * refused too (the demo is wiped every night and sends nothing). Everything else can be tried.
 */
final class LiveDemoGuard
{
    private const BLOCKED = [
        'api.v1.signup',
        'api.v1.auth.password',
        'api.v1.auth.logout-everywhere',
        'api.v1.auth.email.resend',
        'api.v1.auth.forgot',
        'api.v1.auth.reset',
        'api.v1.two-factor.*',
        'api.v1.notifications.push.*',
        'api.v1.notifications.school.provider*',
        'api.v1.members.status',
        'api.v1.members.roles',
        'api.v1.invitations.accept',
        'api.v1.closure.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! LiveDemo::on() || $request->isMethodSafe()) {
            return $next($request);
        }

        $settings = $request->input('settings');
        $twoFactorForStaff = $request->routeIs('api.v1.school.settings') && is_array($settings)
            && filter_var($settings['security.require_two_factor_staff'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($request->routeIs(...self::BLOCKED) || $twoFactorForStaff) {
            return response()->json([
                'message' => __('This is the live demo, so this cannot be changed here. Start your own free school to try it.'),
                'code' => 'demo_blocked',
            ], 403);
        }

        return $next($request);
    }
}
