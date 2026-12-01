<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser sign-in needs a session cookie. Sanctum gives one only to requests from the
 * app's own address (SANCTUM_STATEFUL_DOMAINS / APP_URL). Refuse early, before any
 * account or school is created, instead of failing half-way.
 */
final class RequireSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return response()->json([
                'message' => __('Please open SchoolMS from its own web address to sign in.'),
                'code' => 'session_unavailable',
            ], 400);
        }

        return $next($request);
    }
}
