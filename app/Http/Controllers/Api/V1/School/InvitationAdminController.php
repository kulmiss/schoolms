<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Access\Access;
use App\Access\DefaultRoles;
use App\Auth\LoginIdentifier;
use App\Http\Controllers\Controller;
use App\Invitations\InvitationNotification;
use App\Invitations\InvitationService;
use App\Models\Invitation;
use App\Models\Role;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

final class InvitationAdminController extends Controller
{
    public function index(): JsonResponse
    {
        $invitations = Invitation::query()->whereNull('accepted_at')->latest('id')->limit(200)->get()
            ->map(fn (Invitation $i): array => [
                'id' => $i->ulid,
                'name' => $i->name,
                'email' => $i->email,
                'phone' => $i->phone,
                'role_key' => $i->role_key,
                'expires_at' => $i->expires_at->toIso8601String(),
                'expired' => ! $i->expires_at->isFuture(),
            ]);

        return response()->json(['data' => $invitations]);
    }

    public function store(Request $request, InvitationService $service, Access $access, CurrentSchool $context): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'role' => ['required', 'string', 'max:32'],
        ]);

        $phone = isset($data['phone']) ? LoginIdentifier::normalizePhone((string) $data['phone']) : null;

        if (isset($data['phone']) && $phone === null) {
            abort(422, __('Write the phone number with the country code, for example +254 700 000 000.'));
        }

        $role = Role::query()->where('key', $data['role'])->first();
        $actor = $this->currentUser($request);

        if ($role === null || $role->key === DefaultRoles::OWNER) {
            abort(422, __('Choose a valid role.'));
        }

        if (! $access->isOwner($actor) && array_diff($role->permissions, $access->permissions($actor)) !== []) {
            abort(403, __('You cannot give a role with more rights than you have.'));
        }

        $result = $service->create([
            'name' => (string) $data['name'],
            'email' => isset($data['email']) ? (string) $data['email'] : null,
            'phone' => $phone,
            'role_key' => $role->key,
        ], $actor);

        if ($result['invitation']->email !== null) {
            Notification::route('mail', $result['invitation']->email)->notify(new InvitationNotification(
                (string) $context->get()?->name,
                $result['invitation']->name,
                $result['token'],
                $result['code'],
            ));
        }

        // The code is shown once, so staff can send it by SMS or on paper.
        return response()->json([
            'id' => $result['invitation']->ulid,
            'code' => $result['code'],
            'link' => url('/invite/'.$result['token']),
        ], 201);
    }

    public function destroy(Invitation $invitation): JsonResponse
    {
        $invitation->delete();

        return response()->json(['ok' => true]);
    }
}
