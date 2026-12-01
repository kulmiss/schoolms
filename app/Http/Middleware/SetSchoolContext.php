<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Access\Access;
use App\Models\Membership;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the school for this request from the signed-in user's memberships.
 *
 * The school is taken from the "X-School" header (API/mobile) or the session
 * (web). It is only accepted when the user has an ACTIVE membership there.
 * With exactly one membership, that school is used automatically.
 */
final class SetSchoolContext
{
    public const HEADER = 'X-School';

    public const SESSION_KEY = 'school_ulid';

    public function __construct(
        private readonly CurrentSchool $context,
        private readonly Access $access,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Start every request clean (long-running workers and tests reuse the container).
        $this->context->forget();
        $this->access->flush();

        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $memberships = $user->activeMemberships();
        $wanted = $request->header(self::HEADER) ?? ($request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null);

        $membership = null;

        if (is_string($wanted) && $wanted !== '') {
            $wanted = strtolower($wanted);
            $membership = $memberships->first(fn (Membership $m): bool => $m->school?->ulid === $wanted);

            if ($membership === null) {
                abort(403, __('You are not a member of this school.'));
            }
        } elseif ($memberships->count() === 1) {
            $membership = $memberships->first();
        }

        if ($membership instanceof Membership && $membership->school !== null) {
            $this->context->set($membership->school);
        }

        return $next($request);
    }
}
