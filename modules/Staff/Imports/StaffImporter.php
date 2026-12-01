<?php

declare(strict_types=1);

namespace Modules\Staff\Imports;

use App\Access\Access;
use App\Access\DefaultRoles;
use App\Auth\LoginIdentifier;
use App\Imports\ImportColumn;
use App\Imports\Importer;
use App\Imports\RowCheck;
use App\Invitations\InvitationNotification;
use App\Invitations\InvitationService;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Role;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Staff from a list: each row becomes an invitation with a role (D66). People with an email get
 * the invitation by email; for everybody the one-time code is shown once after the import,
 * so the school can send it by SMS or on paper.
 */
final class StaffImporter implements Importer
{
    public function __construct(
        private readonly Access $access,
        private readonly InvitationService $invitations,
        private readonly CurrentSchool $context,
    ) {}

    public function key(): string
    {
        return 'staff';
    }

    public function label(): string
    {
        return 'imports.types.staff';
    }

    public function permission(): string
    {
        return 'members.invite';
    }

    public function module(): string
    {
        return 'staff';
    }

    public function columns(User $user): array
    {
        return [
            new ImportColumn('name', 'imports.columns.name', true, 'Tigist Haile'),
            new ImportColumn('email', 'imports.columns.email', false, 'tigist@example.com', 'imports.help.staff_contact'),
            new ImportColumn('phone', 'imports.columns.phone', false, '+251 911 222 333', 'imports.help.staff_phone'),
            new ImportColumn('role', 'imports.columns.role', true, 'teacher', 'imports.help.role'),
        ];
    }

    public function check(array $rows, User $user): array
    {
        $roles = $this->roles($user);
        $seen = [];
        $checks = [];

        foreach ($rows as $row) {
            $check = new RowCheck;
            $name = $row['name'] ?? null;
            $email = isset($row['email']) ? mb_strtolower((string) $row['email']) : null;
            $phone = $row['phone'] ?? null;

            if ($name === null) {
                $check->error('name', __('Required.'));
            } elseif (mb_strlen($name) > 255) {
                $check->error('name', __('At most :max letters.', ['max' => '255']));
            }

            if ($email === null && $phone === null) {
                $check->error('email', __('Write an email or a phone number.'));
            }

            if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $check->error('email', __('Not an email address.'));
            }

            $normalPhone = $phone === null ? null : LoginIdentifier::normalizePhone($phone);

            if ($phone !== null && $normalPhone === null) {
                $check->error('phone', __('Write the phone number with the country code, for example +254 700 000 000.'));
            }

            $role = $roles[mb_strtolower((string) ($row['role'] ?? ''))] ?? null;

            if (($row['role'] ?? null) === null) {
                $check->error('role', __('Required.'));
            } elseif ($role === false) {
                $check->error('role', __('You cannot give a role with more rights than you have.'));
            } elseif ($role === null) {
                $check->error('role', __('Choose a valid role.'));
            }

            if ($check->ok()) {
                foreach (array_filter([$email, $normalPhone]) as $contact) {
                    if (isset($seen[$contact])) {
                        $check->duplicate = __('The same person is in the file twice.');
                    }

                    $seen[$contact] = true;
                }

                $check->duplicate ??= $this->existing($email, $normalPhone);
            }

            $checks[] = $check;
        }

        return $checks;
    }

    public function checkRun(array $rows, User $user): ?string
    {
        return null;
    }

    public function save(array $row, User $user): array
    {
        $role = $this->roles($user)[mb_strtolower((string) $row['role'])] ?? null;
        $role instanceof Role || abort(422, __('Choose a valid role.'));
        $email = isset($row['email']) ? mb_strtolower((string) $row['email']) : null;

        $result = $this->invitations->create([
            'name' => (string) $row['name'],
            'email' => $email,
            'phone' => isset($row['phone']) ? LoginIdentifier::normalizePhone((string) $row['phone']) : null,
            'role_key' => $role->key,
        ], $user);

        if ($email !== null) {
            $schoolName = (string) $this->context->get()?->name;
            // Sent only when the whole import is saved.
            DB::afterCommit(fn () => Notification::route('mail', $email)->notify(new InvitationNotification(
                $schoolName, (string) $row['name'], $result['token'], $result['code'],
            )));
        }

        return ['label' => (string) $row['name'].' · '.__($role->name), 'code' => $result['code']];
    }

    /**
     * Prebuilt roles by key and by name (lower case); false = a role with more rights than the person has.
     *
     * @return array<string, Role|false>
     */
    private function roles(User $user): array
    {
        $mine = $this->access->permissions($user);
        $owner = $this->access->isOwner($user);
        $out = [];

        foreach (Role::query()->whereNotNull('key')->where('key', '!=', DefaultRoles::OWNER)->get() as $role) {
            $allowed = $owner || array_diff($role->permissions, $mine) === [] ? $role : false;
            $out[mb_strtolower((string) $role->key)] = $allowed;
            $out[mb_strtolower((string) __($role->name))] = $allowed;
            $out[str_replace('_', ' ', mb_strtolower((string) $role->key))] = $allowed;
        }

        return $out;
    }

    /** Already a member of the school, or already invited and not yet answered. */
    private function existing(?string $email, ?string $phone): ?string
    {
        $member = Membership::query()->whereHas('user', fn ($u) => $u->where(fn ($w) => $w
            ->when($email !== null, fn ($q) => $q->orWhere('email', $email))
            ->when($phone !== null, fn ($q) => $q->orWhere('phone', $phone))))->with('user')->first();

        if ($member !== null) {
            return (string) __('Already a member of the school: :name.', ['name' => (string) $member->user?->name]);
        }

        $invited = Invitation::query()->whereNull('accepted_at')->where('expires_at', '>', now())
            ->where(fn ($w) => $w
                ->when($email !== null, fn ($q) => $q->orWhere('email', $email))
                ->when($phone !== null, fn ($q) => $q->orWhere('phone', $phone)))
            ->first();

        return $invited === null ? null : (string) __('Already invited: :name.', ['name' => $invited->name]);
    }
}
