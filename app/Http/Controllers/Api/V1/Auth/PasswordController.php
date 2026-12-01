<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PasswordController extends Controller
{
    /** Simple minimum length (brief: "simple minimum length"). */
    public const MIN_LENGTH = 8;

    /**
     * Always answers the same, so it does not reveal which emails have accounts.
     */
    public function forgot(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:255']]);

        Password::sendResetLink(['email' => mb_strtolower($request->string('email')->toString())]);

        return response()->json(['message' => __('If this email has an account, we sent a reset link.')]);
    }

    public function reset(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:'.self::MIN_LENGTH, 'max:255', 'confirmed'],
        ]);

        $status = Password::reset(
            [
                'email' => mb_strtolower($request->string('email')->toString()),
                'password' => $request->string('password')->toString(),
                'token' => $request->string('token')->toString(),
            ],
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return response()->json(['message' => __($status)]);
    }

    public function change(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['nullable', 'string'],
            'password' => ['required', 'string', 'min:'.self::MIN_LENGTH, 'max:255', 'confirmed'],
        ]);

        $user = $this->currentUser($request);

        if ($user->password !== null && ! Hash::check($request->string('current_password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('auth.password')]);
        }

        $user->forceFill(['password' => $request->string('password')->toString()])->save();

        return response()->json(['ok' => true]);
    }
}
