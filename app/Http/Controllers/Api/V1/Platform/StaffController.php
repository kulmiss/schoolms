<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Models\User;
use App\Platform\PlatformAudit;
use App\Platform\PlatformRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The platform owner's helpers (brief): support and billing. They only do their job, and
 * everything they do goes in the private log. A new helper gets a "set your password"
 * email; Super Admin opens for them only after they turn on 2-step sign-in.
 */
final class StaffController extends PlatformController
{
    private const HELPER_ROLES = [PlatformRole::Support->value, PlatformRole::Billing->value];

    public function __construct(private readonly PlatformAudit $audit) {}

    public function index(): JsonResponse
    {
        $staff = User::query()->whereNotNull('platform_role')->orderByRaw("CASE platform_role WHEN 'owner' THEN 0 ELSE 1 END")->orderBy('name')->get();

        return response()->json(['data' => $staff->map(fn (User $u): array => [
            'id' => $u->ulid,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->platform_role,
            'two_factor' => $u->hasTwoFactor(),
            'since' => $u->created_at?->toIso8601ZuluString(),
        ])->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'role' => ['required', Rule::in(self::HELPER_ROLES)],
        ]);
        $email = mb_strtolower(trim($data['email']));

        [$user, $isNew] = DB::transaction(function () use ($data, $email): array {
            $user = User::query()->where('email', $email)->lockForUpdate()->first();

            if ($user !== null && $user->platform_role !== null) {
                abort(409, __('This person is already SchoolMS staff.'));
            }

            $isNew = $user === null;
            $user ??= User::query()->create([
                'name' => trim($data['name']),
                'email' => $email,
                // Nobody knows this password: the helper sets their own from the email link.
                'password' => Str::password(40),
            ]);
            $user->forceFill(['platform_role' => $data['role']])->save();

            $this->audit->record('staff.added', null, ['type' => 'user', 'id' => $user->ulid, 'label' => $user->name], [
                'role' => ['old' => null, 'new' => $data['role']],
                'new_account' => ['new' => $isNew],
            ]);

            return [$user, $isNew];
        });

        if ($isNew) {
            Password::sendResetLink(['email' => $email]);
        }

        return response()->json(['id' => $user->ulid, 'new_account' => $isNew], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(self::HELPER_ROLES)]]);
        $this->helper($request, $user);

        if ($user->platform_role !== $data['role']) {
            DB::transaction(function () use ($user, $data): void {
                $old = $user->platform_role;
                $user->forceFill(['platform_role' => $data['role']])->save();
                $this->audit->record('staff.role_changed', null, ['type' => 'user', 'id' => $user->ulid, 'label' => $user->name], [
                    'role' => ['old' => $old, 'new' => $data['role']],
                ]);
            });
        }

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->helper($request, $user);

        DB::transaction(function () use ($user): void {
            $old = $user->platform_role;
            // The account stays (it may belong to a school too); only the Super Admin role goes.
            $user->forceFill(['platform_role' => null])->save();
            $this->audit->record('staff.removed', null, ['type' => 'user', 'id' => $user->ulid, 'label' => $user->name], [
                'role' => ['old' => $old, 'new' => null],
            ]);
        });

        return response()->json(['ok' => true]);
    }

    /** Only helpers can be changed: never the owner, never yourself. */
    private function helper(Request $request, User $user): void
    {
        if (! in_array($user->platform_role, self::HELPER_ROLES, true) || $user->id === $this->staff($request)->id) {
            abort(404);
        }
    }
}
