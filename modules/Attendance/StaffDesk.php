<?php

declare(strict_types=1);

namespace Modules\Attendance;

use App\Models\Membership;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Staff\Models\StaffProfile;

/**
 * Staff check in and out: from their own phone, or with their card at the gate.
 * One row per person per day; times are kept as instants, days in school time.
 */
final class StaffDesk
{
    /** A second scan within this time is the same arrival, not a check-out. */
    private const DOUBLE_SCAN_MINUTES = 2;

    public function __construct(private readonly CurrentSchool $context) {}

    public function isStaff(Membership $membership): bool
    {
        return $membership->status === Membership::STATUS_ACTIVE
            && StaffProfile::query()->where('membership_id', $membership->id)->exists();
    }

    public function today(Membership $membership, CarbonImmutable $at): ?StaffAttendance
    {
        return StaffAttendance::query()->where('membership_id', $membership->id)->where('on_date', $this->day($at))->first();
    }

    /**
     * "in" or "out". Returns what happened: in, out, already_in, already_out.
     */
    public function set(Membership $membership, string $action, CarbonImmutable $at, string $method): string
    {
        if (! $this->isStaff($membership)) {
            throw ValidationException::withMessages(['action' => __('Only staff check in.')]);
        }

        return DB::transaction(function () use ($membership, $action, $at, $method): string {
            $row = StaffAttendance::query()->where('membership_id', $membership->id)->where('on_date', $this->day($at))->lockForUpdate()->first();

            if ($action === 'in') {
                if ($row !== null) {
                    return 'already_in';
                }

                StaffAttendance::query()->create(['membership_id' => $membership->id, 'on_date' => $this->day($at), 'checked_in_at' => $at, 'method' => $method]);

                return 'in';
            }

            if ($row === null) {
                throw ValidationException::withMessages(['action' => __('Check in first.')]);
            }

            if ($row->checked_out_at !== null) {
                return 'already_out';
            }

            $row->update(['checked_out_at' => $at]);

            return 'out';
        });
    }

    /** A card at the gate: the first scan checks in, a later one checks out. */
    public function scan(Membership $membership, CarbonImmutable $at): string
    {
        $row = $this->today($membership, $at);

        if ($row === null) {
            return $this->set($membership, 'in', $at, 'gate');
        }

        if ($row->checked_out_at === null && $row->checked_in_at->diffInMinutes($at) < self::DOUBLE_SCAN_MINUTES) {
            return 'already_in';
        }

        return $this->set($membership, 'out', $at, 'gate');
    }

    private function day(CarbonImmutable $at): string
    {
        return $at->setTimezone($this->context->get()->timezone ?? 'UTC')->toDateString();
    }
}
