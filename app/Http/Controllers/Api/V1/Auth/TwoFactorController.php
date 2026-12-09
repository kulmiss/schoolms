<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Turn 2-step sign-in on (start → confirm with a code) or off (needs the password).
 */
final class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactor $twoFactor) {}

    public function start(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);

        if ($user->hasTwoFactor()) {
            abort(409, __('2-step sign-in is already on.'));
        }

        $secret = $this->twoFactor->newSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null])->save();

        return response()->json([
            'secret' => $secret,
            'qr_svg' => $this->twoFactor->qrSvg($user, $secret),
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:16']]);
        $user = $this->currentUser($request);

        if ($user->two_factor_secret === null || $user->hasTwoFactor()) {
            abort(409, __('Start 2-step sign-in first.'));
        }

        if (! $this->twoFactor->verify($user, $request->string('code')->toString())) {
            throw ValidationException::withMessages(['code' => __('This code is not correct.')]);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return response()->json(['recovery_codes' => $this->twoFactor->newRecoveryCodes($user)]);
    }

    public function newRecoveryCodes(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string']]);
        $user = $this->currentUser($request);
        $this->checkPassword($user->password, $request->string('password')->toString());

        if (! $user->hasTwoFactor()) {
            abort(409, __('2-step sign-in is off.'));
        }

        return response()->json(['recovery_codes' => $this->twoFactor->newRecoveryCodes($user)]);
    }

    public function disable(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string']]);
        $user = $this->currentUser($request);
        $this->checkPassword($user->password, $request->string('password')->toString());

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_slot' => null,
        ])->save();

        return response()->json(['ok' => true]);
    }

    private function checkPassword(?string $hash, string $password): void
    {
        if ($hash === null || ! Hash::check($password, $hash)) {
            throw ValidationException::withMessages(['password' => __('auth.password')]);
        }
    }
}
