<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\School;
use App\Models\User;
use App\Platform\Maintenance;
use App\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A suspended or closed school cannot be used. A read-only school can be read, not changed,
 * except to ask SchoolMS for something (ALWAYS_OPEN): e.g. the owner can still ask for an upgrade.
 * Set by Super Admin (school status) or when a paid plan runs out (App\Billing\BillingCheck).
 * During maintenance (D171) nothing can be changed either, except by SchoolMS staff.
 */
final class EnsureSchoolActive
{
    /**
     * Still open when nothing else can change: asking SchoolMS for help or a plan, and
     * marking news as read or the person's own "Getting started" list. None of these change the school's own data.
     */
    private const ALWAYS_OPEN = ['api.v1.billing.*', 'api.v1.feedback.store', 'api.v1.closure.*', 'api.v1.whats-new.seen', 'api.v1.onboarding.update'];

    public function __construct(
        private readonly CurrentSchool $context,
        private readonly Maintenance $maintenance,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $school = $this->context->get();

        if ($school === null) {
            return $next($request);
        }

        if (in_array($school->status, [School::STATUS_SUSPENDED, School::STATUS_CLOSED], true)) {
            return response()->json([
                'message' => __('This school is paused. Please contact SchoolMS.'),
                'code' => 'school_suspended',
            ], 403);
        }

        if ($request->isMethodSafe() || $request->routeIs(...self::ALWAYS_OPEN)) {
            return $next($request);
        }

        if ($school->status === School::STATUS_READ_ONLY) {
            return response()->json([
                'message' => __('This school is read-only for now. You can look, but not change anything.'),
                'code' => 'school_read_only',
            ], 403);
        }

        $user = $request->user();
        $maintenance = $user instanceof User && $user->platform_role !== null ? null : $this->maintenance->forSchool($school);

        if ($maintenance !== null) {
            return response()->json([
                'message' => $maintenance['message'],
                'code' => 'maintenance',
                'until' => $maintenance['until'],
            ], 503);
        }

        return $next($request);
    }
}
