<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Auth\LoginIdentifier;
use App\Auth\LoginRecorder;
use App\Auth\MePayload;
use App\Auth\PinLockAlert;
use App\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetSchoolContext;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\PinLoginRequest;
use App\Models\Membership;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SessionController extends Controller
{
    /** Wrong PINs allowed before a lock (D17). */
    public const PIN_ATTEMPTS = 5;

    /** Lock time after too many wrong PINs, in seconds (D17: 15 minutes). */
    public const PIN_LOCK_SECONDS = 900;

    public const PASSWORD_ATTEMPTS = 5;

    public const TWO_FACTOR_KEY = 'auth.two_factor_pending';

    public const TWO_FACTOR_TTL = 300;

    public function __construct(
        private readonly LoginIdentifier $identifier,
        private readonly LoginRecorder $recorder,
        private readonly TwoFactor $twoFactor,
        private readonly CurrentSchool $context,
        private readonly PinLockAlert $pinLockAlert,
    ) {}

    public static function pinThrottleKey(string $username): string
    {
        return 'pin:'.LoginIdentifier::normalizeUsername($username);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $login = $request->string('login')->toString();
        $key = 'login:'.sha1(mb_strtolower(trim($login))).'|'.$request->ip();

        $this->ensureNotLocked($key, self::PASSWORD_ATTEMPTS, 'login');

        $user = $this->identifier->find($login);

        if ($user === null || ! $this->passwordMatches($user, $request->string('password')->toString())) {
            if ($user === null) {
                Hash::check($request->string('password')->toString(), $this->dummyHash());
            }

            RateLimiter::hit($key, 60);
            $this->recorder->record($request, $user, 'password', 'failed');

            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        RateLimiter::clear($key);

        return $this->complete($request, $user, 'password', $request->boolean('remember'));
    }

    public function pinLogin(PinLoginRequest $request): JsonResponse
    {
        $username = LoginIdentifier::normalizeUsername($request->string('username')->toString());
        $key = self::pinThrottleKey($username);

        $this->ensureNotLocked($key, self::PIN_ATTEMPTS, 'username');

        $user = User::query()->where('username', $username)->first();
        $pin = $request->string('pin')->toString();
        if ($user === null || $user->pin_hash === null || ! Hash::check($pin, $user->pin_hash)) {
            if ($user === null) {
                Hash::check($pin, $this->dummyHash());
            }

            RateLimiter::hit($key, self::PIN_LOCK_SECONDS);
            $locked = RateLimiter::tooManyAttempts($key, self::PIN_ATTEMPTS);
            $this->recorder->record($request, $user, 'pin', $locked ? 'locked' : 'failed');

            if ($locked && $user !== null) {
                // Telling the school must never break signing in.
                rescue(fn () => $this->pinLockAlert->send($user));
            }

            throw ValidationException::withMessages(['username' => __('auth.failed')]);
        }

        RateLimiter::clear($key);

        return $this->complete($request, $user, 'pin', false);
    }

    public function twoFactorChallenge(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required_without:recovery_code', 'nullable', 'string', 'max:16'],
            'recovery_code' => ['required_without:code', 'nullable', 'string', 'max:32'],
        ]);

        $pending = $request->session()->get(self::TWO_FACTOR_KEY);
        $userId = is_array($pending) && is_int($pending['id'] ?? null) ? $pending['id'] : null;
        $expires = is_array($pending) && is_int($pending['expires'] ?? null) ? $pending['expires'] : 0;
        $remember = is_array($pending) && ($pending['remember'] ?? false) === true;

        if ($userId === null || $expires < now()->getTimestamp()) {
            $request->session()->forget(self::TWO_FACTOR_KEY);

            throw ValidationException::withMessages(['code' => __('Your sign-in took too long. Please sign in again.')]);
        }

        $key = 'two-factor:'.$userId;
        $this->ensureNotLocked($key, 5, 'code');

        $user = User::query()->findOrFail($userId);
        $recovery = $request->input('recovery_code');
        $code = $request->input('code');

        $valid = is_string($recovery) && $recovery !== ''
            ? $this->twoFactor->useRecoveryCode($user, $recovery)
            : is_string($code) && $this->twoFactor->verify($user, $code);

        if (! $valid) {
            RateLimiter::hit($key, 60);
            $this->recorder->record($request, $user, 'two_factor', 'failed');

            throw ValidationException::withMessages(['code' => __('This code is not correct.')]);
        }

        RateLimiter::clear($key);
        $request->session()->forget(self::TWO_FACTOR_KEY);

        return $this->signIn($request, $user, 'two_factor', $remember);
    }

    /**
     * Public: who is signed in on this browser? Answers 200 for guests too (no console error).
     */
    public function session(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');

        return response()->json(['me' => $user instanceof User ? MePayload::for($user, $this->context->get()) : null]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(MePayload::for($this->currentUser($request), $this->context->get()));
    }

    public function selectSchool(Request $request): JsonResponse
    {
        $data = $request->validate(['school' => ['required', 'string', 'max:26']]);

        $user = $this->currentUser($request);
        $membership = $user->activeMemberships()->first(fn (Membership $m): bool => $m->school?->ulid === $data['school']);

        if ($membership === null || $membership->school === null) {
            abort(403, __('You are not a member of this school.'));
        }

        $request->session()->put(SetSchoolContext::SESSION_KEY, $membership->school->ulid);
        $this->context->runAs($membership->school, fn () => $membership->forceFill(['last_used_at' => now()])->save());

        return response()->json(MePayload::for($user, $membership->school));
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    /**
     * "Sign out all devices": ends every other session and every API token.
     */
    public function logoutEverywhere(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);

        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        $user->tokens()->delete();
        $user->setRememberToken(Str::random(60));
        $user->save();
        $request->session()->regenerate();
        $this->recorder->record($request, $user, 'session', 'signed_out_everywhere');

        return response()->json(['ok' => true]);
    }

    private function complete(Request $request, User $user, string $method, bool $remember): JsonResponse
    {
        if ($user->hasTwoFactor()) {
            $request->session()->put(self::TWO_FACTOR_KEY, [
                'id' => $user->id,
                'remember' => $remember,
                'method' => $method,
                'expires' => now()->getTimestamp() + self::TWO_FACTOR_TTL,
            ]);
            $this->recorder->record($request, $user, $method, 'two_factor_required');

            return response()->json(['two_factor' => true]);
        }

        return $this->signIn($request, $user, $method, $remember);
    }

    private function signIn(Request $request, User $user, string $method, bool $remember): JsonResponse
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        $this->recorder->record($request, $user, $method, 'success');

        $memberships = $user->activeMemberships();
        $only = $memberships->count() === 1 ? $memberships->first()?->school : null;

        return response()->json(['two_factor' => false] + MePayload::for($user, $only));
    }

    private function passwordMatches(User $user, string $password): bool
    {
        if ($user->password === null) {
            // Same work as a real check, so timing does not reveal which accounts exist.
            Hash::check($password, $this->dummyHash());

            return false;
        }

        return Hash::check($password, $user->password);
    }

    private function ensureNotLocked(string $key, int $attempts, string $field): void
    {
        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            throw ValidationException::withMessages([
                $field => trans_choice('Too many tries. Please wait :minutes minute.|Too many tries. Please wait :minutes minutes.', $minutes, ['minutes' => $minutes]),
            ])->status(429);
        }
    }

    private function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('not-a-real-password');
    }
}
