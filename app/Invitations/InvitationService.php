<?php

declare(strict_types=1);

namespace App\Invitations;

use App\Activity\ActivityLog;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

final class InvitationService
{
    /** Letters and digits that are easy to read aloud (no 0/O, 1/I/L). */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly CurrentSchool $context,
        private readonly ActivityLog $activity,
    ) {}

    /**
     * Creates an invitation in the CURRENT school. Returns the plain link token and code ONCE.
     *
     * @param  array{name: string, email?: string|null, phone?: string|null, role_key?: string|null}  $data
     * @return array{invitation: Invitation, token: string, code: string}
     */
    public function create(array $data, ?User $inviter): array
    {
        $token = Str::random(48);
        $code = $this->newCode();

        $invitation = Invitation::query()->create([
            'name' => $data['name'],
            'email' => isset($data['email']) ? mb_strtolower($data['email']) : null,
            'phone' => $data['phone'] ?? null,
            'role_key' => $data['role_key'] ?? null,
            'token_hash' => Invitation::hashSecret($token),
            'code_hash' => Invitation::hashSecret($code),
            'invited_by' => $inviter?->id,
            'expires_at' => now()->addDays(Invitation::VALID_DAYS),
        ]);

        return ['invitation' => $invitation, 'token' => $token, 'code' => $code];
    }

    /**
     * Finds an invitation by link token or code, in ANY school (the person is not signed in yet).
     */
    public function find(string $tokenOrCode): ?Invitation
    {
        $hash = Invitation::hashSecret($tokenOrCode);

        return $this->context->bypass(fn (): ?Invitation => Invitation::query()
            ->with('school')
            ->where(fn ($q) => $q->where('token_hash', $hash)->orWhere('code_hash', $hash))
            ->first());
    }

    /**
     * Adds the person to the school. Safe to call twice (no duplicate memberships).
     */
    public function accept(Invitation $invitation, User $user): Membership
    {
        $school = $invitation->school ?? throw new LogicException('This invitation has no school.');

        // The person joining did it, even if they are not signed in yet (new account).
        return $this->activity->as($user, fn (): Membership => $this->context->runAs($school, fn (): Membership => DB::transaction(function () use ($invitation, $user): Membership {
            $membership = Membership::query()->withTrashed()->firstOrNew(['user_id' => $user->id]);

            if ($membership->trashed()) {
                $membership->restore();
            }

            $membership->status = Membership::STATUS_ACTIVE;
            $membership->save();

            $invitation->forceFill(['accepted_at' => now(), 'accepted_user_id' => $user->id])->save();

            event(new InvitationAccepted($invitation, $membership));

            return $membership;
        })));
    }

    private function newCode(): string
    {
        do {
            $code = '';

            for ($i = 0; $i < 10; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }

            $exists = $this->context->bypass(fn (): bool => Invitation::query()->where('code_hash', Invitation::hashSecret($code))->exists());
        } while ($exists);

        return $code;
    }
}
