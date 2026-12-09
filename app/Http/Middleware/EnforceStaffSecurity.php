<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Access\Access;
use App\Models\User;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * School security settings for STAFF (parents and students are never affected):
 * - auto sign-out after N idle minutes (browser sessions only),
 * - 2-step sign-in required (only on school data routes: "staff.security:two-factor").
 */
final class EnforceStaffSecurity
{
    public const LAST_SEEN_KEY = 'staff.last_seen_at';

    public function __construct(
        private readonly CurrentSchool $context,
        private readonly Access $access,
        private readonly SchoolSettings $settings,
    ) {}

    public function handle(Request $request, Closure $next, string $check = 'idle'): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $this->context->has() || ! $this->access->isStaff($user)) {
            return $next($request);
        }

        if ($check === 'two-factor' && $this->settings->bool('security.require_two_factor_staff') && ! $user->hasTwoFactor()) {
            return response()->json([
                'message' => __('Your school asks staff to turn on 2-step sign-in first.'),
                'code' => 'two_factor_setup_required',
            ], 403);
        }

        if ($check === 'idle' && $request->hasSession() && Auth::guard('web')->check()) {
            $minutes = $this->settings->int('security.staff_idle_minutes');
            $now = now()->getTimestamp();
            $last = $request->session()->get(self::LAST_SEEN_KEY);

            if ($minutes > 0 && is_int($last) && $now - $last > $minutes * 60) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return response()->json([
                    'message' => __('You were signed out because you were inactive.'),
                    'code' => 'idle_timeout',
                ], 401);
            }

            $request->session()->put(self::LAST_SEEN_KEY, $now);
        }

        return $next($request);
    }
}
