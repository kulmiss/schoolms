<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Auth\LoginRecorder;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * "Sign in with Google" for people who ALREADY have an account (invited by a school).
 * It never creates new accounts.
 */
final class GoogleController extends Controller
{
    public function __construct(private readonly LoginRecorder $recorder) {}

    public function redirect(): SymfonyRedirect
    {
        if (! self::configured()) {
            return redirect('/sign-in?error=google_off');
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! self::configured()) {
            return redirect('/sign-in?error=google_off');
        }

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable) {
            return redirect('/sign-in?error=google_failed');
        }

        if (! $google instanceof GoogleUser) {
            return redirect('/sign-in?error=google_failed');
        }

        $user = User::query()->where('google_id', (string) $google->getId())->first();

        if ($user === null) {
            $email = mb_strtolower((string) $google->getEmail());
            $verified = ($google->getRaw()['email_verified'] ?? false) === true;

            if ($email === '' || ! $verified) {
                return redirect('/sign-in?error=google_unverified');
            }

            $user = User::query()->where('email', $email)->first();

            if ($user === null) {
                $this->recorder->record($request, null, 'google', 'no_account');

                return redirect('/sign-in?error=no_account');
            }

            $user->forceFill(['google_id' => (string) $google->getId()])->save();
        }

        if ($user->hasTwoFactor()) {
            $request->session()->put(SessionController::TWO_FACTOR_KEY, [
                'id' => $user->id,
                'remember' => false,
                'method' => 'google',
                'expires' => now()->getTimestamp() + SessionController::TWO_FACTOR_TTL,
            ]);
            $this->recorder->record($request, $user, 'google', 'two_factor_required');

            return redirect('/two-factor');
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        $this->recorder->record($request, $user, 'google', 'success');

        return redirect('/');
    }

    public static function configured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }
}
