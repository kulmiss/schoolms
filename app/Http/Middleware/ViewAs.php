<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\School;
use App\Models\User;
use App\Platform\Impersonation;
use App\Platform\PlatformAudit;
use App\Platform\PlatformRole;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers each request as the school user the platform owner is viewing as (D162).
 *
 * The owner stays signed in as themselves; only this request's user is swapped, and the
 * owner is put back before the session is saved (so the session never holds the other
 * person's password check). Runs before sign-in checks and before the school is chosen.
 * - After 60 minutes, or when the person or school can no longer be viewed, the view ends.
 * - The owner cannot change the person's own sign-in (password, 2-step, devices, email).
 * - Every change (not a read) goes in the owner's private log.
 * - "Sign out" ends the view; the owner stays signed in.
 */
final class ViewAs
{
    /** The person's own sign-in and devices: never changed by someone viewing as them. */
    private const BLOCKED = [
        'api.v1.auth.password',
        'api.v1.auth.logout-everywhere',
        'api.v1.auth.email.resend',
        'api.v1.auth.school',
        'api.v1.two-factor.*',
        'api.v1.notifications.push.*',
        'api.v1.invitations.accept',
        'api.v1.signup',
    ];

    public function __construct(
        private readonly Impersonation $impersonation,
        private readonly PlatformAudit $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $data = Impersonation::current($request);

        if ($data === null) {
            return $next($request);
        }

        $guard = Auth::guard('web');
        $owner = $guard->user();

        // Not the owner who started it (or signed out): forget it quietly.
        if (! $owner instanceof User || $owner->id !== $data['owner']) {
            $request->session()->forget(Impersonation::SESSION_KEY);

            return $next($request);
        }

        // The end button: handled by its controller while the owner is the user. The app
        // still names the viewed school, where the owner is not a member: drop it.
        if ($request->routeIs('api.v1.auth.view-as.end')) {
            $request->headers->remove(SetSchoolContext::HEADER);

            return $next($request);
        }

        $target = User::query()->find($data['user']);
        $school = School::query()->find($data['school']);
        $why = null;

        if (now()->getTimestamp() >= $data['expires']) {
            $why = 'timeout';
        } elseif ($owner->platform_role !== PlatformRole::Owner->value || ! $owner->hasTwoFactor()
            || $target === null || $school === null || $this->impersonation->canViewAs($owner, $target, $school) !== null) {
            $why = 'invalid';
        }

        if ($why !== null) {
            $this->impersonation->end($request, $why);

            return response()->json([
                'message' => $why === 'timeout' ? __('Viewing as this person ended after 60 minutes.') : __('Viewing as this person has ended.'),
                'code' => 'view_as_ended',
            ], 409);
        }

        /** @var User $target */
        /** @var School $school */
        if ($request->routeIs('api.v1.auth.logout')) {
            $this->impersonation->end($request, 'ended');

            return response()->json(['ok' => true, 'view_as_ended' => true]);
        }

        if ($request->routeIs(...self::BLOCKED)) {
            return response()->json([
                'message' => __('You cannot change this while viewing as someone.'),
                'code' => 'view_as_blocked',
            ], 403);
        }

        $request->attributes->set(Impersonation::INFO_ATTRIBUTE, [
            'name' => $target->name,
            'school' => $school->name,
            'ends_at' => now()->setTimestamp($data['expires'])->toIso8601ZuluString(),
        ]);
        // This request only works in the school chosen for the view.
        $request->headers->set(SetSchoolContext::HEADER, $data['school_ulid']);
        // Both guards the app reads (session and API): a guard kept from an earlier request
        // (long-running workers) must not answer with the owner.
        $api = Auth::guard('sanctum');
        $guard->setUser($target);
        $api->setUser($target);

        try {
            $response = $next($request);
        } finally {
            // Put the owner back before the session is saved.
            $guard->setUser($owner);
            $api->setUser($owner);
        }

        // The owner is the signed-in user again here, so the log names the owner.
        if (! $request->isMethodSafe()) {
            $this->audit->record('impersonation.action', $school, Impersonation::subject($target), [
                'session' => ['new' => $data['id']],
                'method' => ['new' => $request->method()],
                'path' => ['new' => '/'.ltrim($request->path(), '/')],
                'route' => ['new' => $request->route()?->getName()],
                'status' => ['new' => $response->getStatusCode()],
            ]);
        }

        return $response;
    }
}
