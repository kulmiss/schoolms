<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class VerifyEmailController extends Controller
{
    /**
     * The link in the email (signed URL). Works even when not signed in on this device.
     */
    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = User::query()->where('ulid', $id)->first();

        if ($user === null || $user->email === null || ! hash_equals(sha1($user->email), $hash)) {
            return redirect('/sign-in?error=verify_failed');
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect('/?verified=1');
    }

    public function resend(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);

        if ($user->email !== null && ! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json(['ok' => true]);
    }
}
