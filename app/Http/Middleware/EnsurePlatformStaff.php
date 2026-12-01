<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Platform\PlatformRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Super Admin routes: platform staff with the ability, and always with 2-step sign-in on.
 * Everyone else gets 404, so the area does not reveal itself.
 *
 * Usage: ->middleware('platform:schools.view')
 */
final class EnsurePlatformStaff
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $user = $request->user();
        $role = $user instanceof User && $user->platform_role !== null ? PlatformRole::tryFrom($user->platform_role) : null;

        if ($role === null) {
            abort(404);
        }

        if (! $user->hasTwoFactor()) {
            return response()->json([
                'message' => __('Turn on 2-step sign-in to use Super Admin.'),
                'code' => 'two_factor_setup_required',
            ], 403);
        }

        if (! $role->can($ability)) {
            abort(403);
        }

        return $next($request);
    }
}
