<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Auth\LoginRecorder;
use App\Auth\MePayload;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetSchoolContext;
use App\Models\School;
use App\Models\User;
use App\Schools\SchoolRules;
use App\Schools\SignupService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * A school signs itself up (no trial: it starts on the Free plan).
 */
final class SignupController extends Controller
{
    public function store(Request $request, SignupService $signup, LoginRecorder $recorder): JsonResponse
    {
        $user = $request->user();
        $basics = SchoolRules::basics();

        $rules = [
            'school_name' => $basics['name'],
            'country' => $basics['country'],
            'currency' => $basics['currency'],
            'timezone' => $basics['timezone'],
            'calendar' => $basics['calendar'],
        ];

        if (! $user instanceof User) {
            $request->merge(['email' => mb_strtolower(trim($request->string('email')->toString()))]);
            $rules += [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
                'password' => ['required', 'string', 'min:'.PasswordController::MIN_LENGTH, 'max:255', 'confirmed'],
            ];
        }

        $data = $request->validate($rules);

        if ($user instanceof User && School::query()->where('owner_id', $user->id)->exists()) {
            abort(409, __('You already own a school. One account can own one school.'));
        }

        $school = DB::transaction(function () use ($user, $data, $signup): array {
            $owner = $user instanceof User ? $user : User::query()->create([
                'name' => (string) $data['name'],
                'email' => (string) $data['email'],
                'password' => (string) $data['password'],
            ]);

            return [$owner, $signup->register($owner, [
                'school_name' => (string) $data['school_name'],
                'country' => (string) $data['country'],
                'currency' => (string) $data['currency'],
                'timezone' => (string) $data['timezone'],
                'calendar' => (string) $data['calendar'],
            ])];
        });

        [$owner, $created] = $school;

        if (! $user instanceof User) {
            event(new Registered($owner));
            Auth::guard('web')->login($owner);
            $request->session()->regenerate();
            $recorder->record($request, $owner, 'signup', 'success');
        }

        $request->session()->put(SetSchoolContext::SESSION_KEY, $created->ulid);

        return response()->json(MePayload::for($owner, $created), 201);
    }
}
