<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Access\Access;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Attendance\Models\StaffAttendance;
use Modules\Attendance\StaffDesk;
use Modules\Calendar\SchoolCalendar;
use Modules\Staff\Models\StaffProfile;

/**
 * Staff check-in: my own (from my phone) and the office's list of a day.
 */
final class StaffAttendanceController extends Controller
{
    public function __construct(
        private readonly Access $access,
        private readonly CurrentSchool $context,
        private readonly SchoolCalendar $calendar,
        private readonly SchoolSettings $settings,
        private readonly StaffDesk $desk,
    ) {}

    public function mine(Request $request): JsonResponse
    {
        $membership = $this->access->membership($this->currentUser($request)) ?? abort(403);

        return response()->json([
            'self_allowed' => $this->settings->bool('attendance.staff_self'),
            'today' => $this->present($this->desk->today($membership, CarbonImmutable::now())),
        ]);
    }

    public function check(Request $request): JsonResponse
    {
        $action = (string) $request->validate(['action' => ['required', 'string', 'in:in,out']])['action'];
        $membership = $this->access->membership($this->currentUser($request)) ?? abort(403);

        if (! $this->settings->bool('attendance.staff_self')) {
            abort(403, (string) __('Your school checks staff in at the gate only.'));
        }

        $result = $this->desk->set($membership, $action, CarbonImmutable::now(), 'self');

        return response()->json(['result' => $result, 'today' => $this->present($this->desk->today($membership, CarbonImmutable::now()))]);
    }

    /** Every staff member on a day: in, out, or not seen. */
    public function day(Request $request): JsonResponse
    {
        $date = (string) ($request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? $this->calendar->today());
        $rows = StaffAttendance::query()->where('on_date', $date)->get()->keyBy('membership_id');
        $members = Membership::query()->with('user')->where('status', Membership::STATUS_ACTIVE)
            ->whereIn('id', StaffProfile::query()->select('membership_id'))->get()
            ->sortBy(fn (Membership $m): string => (string) $m->user?->name)->values();

        return response()->json([
            'date' => $date,
            'open' => $this->calendar->isOpen($date),
            'data' => $members->map(fn (Membership $m): array => [
                'id' => $m->ulid,
                'name' => $m->user?->name,
            ] + ($this->present($rows->get($m->id)) ?? ['in' => null, 'out' => null, 'method' => null]))->all(),
        ]);
    }

    /**
     * @return array{in: string, out: string|null, method: string}|null
     */
    private function present(?StaffAttendance $row): ?array
    {
        if ($row === null) {
            return null;
        }

        $zone = $this->context->get()->timezone ?? 'UTC';

        return [
            'in' => $row->checked_in_at->setTimezone($zone)->format('H:i'),
            'out' => $row->checked_out_at?->setTimezone($zone)->format('H:i'),
            'method' => $row->method,
        ];
    }
}
