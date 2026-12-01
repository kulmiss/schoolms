<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Auth\LoginIdentifier;
use App\Auth\LoginRecorder;
use App\Auth\MePayload;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SetSchoolContext;
use App\Invitations\InvitationService;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class InvitationController extends Controller
{
    public function __construct(private readonly InvitationService $invitations) {}

    /**
     * Public: show who invited you (from a link token or a code).
     */
    public function show(string $tokenOrCode): JsonResponse
    {
        $invitation = $this->usable($tokenOrCode);

        return response()->json([
            'school' => $invitation->school?->name,
            'name' => $invitation->name,
            'email' => $invitation->email,
            'existing_account' => $invitation->email !== null && User::query()->where('email', $invitation->email)->exists(),
        ]);
    }

    /**
     * Accept: signed-in people just join; new people create an account here.
     */
    public function accept(Request $request, LoginRecorder $recorder): JsonResponse
    {
        $request->validate(['invitation' => ['required', 'string', 'max:64']]);
        $invitation = $this->usable($request->string('invitation')->toString());
        $user = $request->user();

        if (! $user instanceof User) {
            if ($invitation->email !== null && User::query()->where('email', $invitation->email)->exists()) {
                abort(409, __('You already have an account. Please sign in first, then open the invitation again.'));
            }

            if (is_string($request->input('username'))) {
                $request->merge(['username' => LoginIdentifier::normalizeUsername($request->string('username')->toString())]);
            }

            $data = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                // Without email or phone, a username is the only way to sign in later.
                'username' => [
                    Rule::requiredIf($invitation->email === null && $invitation->phone === null),
                    'nullable', 'string', 'max:32', Rule::unique('users', 'username'),
                ],
                'password' => ['required', 'string', 'min:'.PasswordController::MIN_LENGTH, 'max:255', 'confirmed'],
            ]);

            $username = isset($data['username']) && $data['username'] !== '' ? $data['username'] : null;

            if ($username !== null && ! LoginIdentifier::isValidUsername($username)) {
                abort(422, __('This username is not allowed.'));
            }

            $user = DB::transaction(fn (): User => User::query()->create([
                'name' => $data['name'],
                'email' => $invitation->email,
                'phone' => $invitation->phone,
                'username' => $username,
                'password' => $data['password'],
            ]));

            if ($invitation->email !== null && $this->cameByEmailLink($request, $invitation)) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            $recorder->record($request, $user, 'invitation', 'success');
        }

        $membership = $this->invitations->accept($invitation, $user);
        $request->session()->put(SetSchoolContext::SESSION_KEY, $invitation->school?->ulid);

        return response()->json(MePayload::for($user, $invitation->school) + ['membership' => $membership->ulid]);
    }

    private function usable(string $tokenOrCode): Invitation
    {
        $invitation = $this->invitations->find($tokenOrCode);

        if ($invitation === null || ! $invitation->isUsable() || $invitation->school === null) {
            abort(404, __('This invitation is not valid or has expired.'));
        }

        return $invitation;
    }

    /**
     * A long link token proves the person read the invitation email; a short code does not.
     */
    private function cameByEmailLink(Request $request, Invitation $invitation): bool
    {
        return hash_equals($invitation->token_hash, Invitation::hashSecret($request->string('invitation')->toString()));
    }
}
