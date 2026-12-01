<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Features\Features;
use App\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware: "feature:attendance" or "feature:attendance.qr".
 * Blocks the route when the module/feature is OFF for the current school.
 */
final class EnsureFeatureEnabled
{
    public function __construct(
        private readonly CurrentSchool $context,
        private readonly Features $features,
    ) {}

    public function handle(Request $request, Closure $next, string $key): Response
    {
        $school = $this->context->get();

        if ($school === null) {
            abort(403, __('Please choose a school first.'));
        }

        if (! $this->features->enabled($key, $school)) {
            abort(403, __('This feature is turned off for your school.'));
        }

        return $next($request);
    }
}
