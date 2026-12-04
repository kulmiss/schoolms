<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\School;
use App\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A suspended or closed school cannot be used. A read-only school can be read, not changed,
 * except its plan page: the owner can still ask for an upgrade (api.v1.billing.* routes).
 * Set by Super Admin (school status) or when a paid plan runs out (App\Billing\BillingCheck).
 */
final class EnsureSchoolActive
{
    public function __construct(private readonly CurrentSchool $context) {}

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

        if ($school->status === School::STATUS_READ_ONLY && ! $request->isMethodSafe() && ! $request->routeIs('api.v1.billing.*')) {
            return response()->json([
                'message' => __('This school is read-only for now. You can look, but not change anything.'),
                'code' => 'school_read_only',
            ], 403);
        }

        return $next($request);
    }
}
