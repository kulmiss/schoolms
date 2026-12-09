<?php

declare(strict_types=1);

namespace Modules\Staff;

use App\Access\Access;
use App\Models\Membership;
use App\Support\Sequences;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\DB;
use Modules\Staff\Models\StaffProfile;

/**
 * Staff records are made automatically when someone gets a staff role (or a custom role),
 * with a gap-free staff number like "HS-S0001" (D65).
 */
final class StaffProfiles
{
    public function __construct(
        private readonly Sequences $sequences,
        private readonly CurrentSchool $context,
        private readonly Access $access,
    ) {}

    /** True for active members with a staff role or a custom role (same rule as Access::isStaff). */
    public function isStaff(Membership $membership): bool
    {
        $membership->loadMissing('user');

        return $membership->status === Membership::STATUS_ACTIVE
            && $membership->user !== null
            && $this->access->isStaff($membership->user);
    }

    /** The staff record of a member, made now if it does not exist yet. */
    public function ensure(Membership $membership): StaffProfile
    {
        $existing = StaffProfile::query()->where('membership_id', $membership->id)->first();

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($membership): StaffProfile {
            $again = StaffProfile::query()->where('membership_id', $membership->id)->lockForUpdate()->first();

            if ($again !== null) {
                return $again;
            }

            $code = (string) $this->context->get()?->code;

            // A number in use (for example typed by hand later) is skipped.
            do {
                $number = $code.'-S'.str_pad((string) $this->sequences->next('staff_no'), 4, '0', STR_PAD_LEFT);
            } while (StaffProfile::query()->where('staff_no', $number)->exists());

            return StaffProfile::query()->create(['membership_id' => $membership->id, 'staff_no' => $number]);
        }, Sequences::RETRIES);
    }
}
