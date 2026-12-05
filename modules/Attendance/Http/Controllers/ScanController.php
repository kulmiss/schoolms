<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Access\Access;
use App\Features\Features;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Attendance\Cards;
use Modules\Attendance\Gate;
use Modules\Attendance\StaffDesk;
use Modules\Students\Models\Student;

/**
 * The gate kiosk (D75): one scan = a student arrives, or a staff member checks in / out.
 */
final class ScanController extends Controller
{
    public function __construct(
        private readonly Access $access,
        private readonly Cards $cards,
        private readonly CurrentSchool $context,
        private readonly Features $features,
        private readonly Gate $gate,
        private readonly StaffDesk $staff,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:100'],
            // When the kiosk scanned it (it may send later after a network cut); today only.
            'scanned_at' => ['nullable', 'date'],
        ]);
        $school = $this->context->get() ?? abort(404);
        $now = CarbonImmutable::now();
        $at = isset($data['scanned_at']) ? CarbonImmutable::parse((string) $data['scanned_at']) : $now;

        if ($at->greaterThan($now->addMinutes(2)) || $at->setTimezone($school->timezone)->toDateString() !== $now->setTimezone($school->timezone)->toDateString()) {
            throw ValidationException::withMessages(['scanned_at' => __('Scans are kept for today only.')]);
        }

        $card = $this->cards->find((string) $data['code'])
            ?? throw ValidationException::withMessages(['code' => __('This card is not known here. It may be an old card.')]);
        $time = $at->setTimezone($school->timezone)->format('H:i');

        if ($card->holder_type === 'student') {
            $student = Student::query()->find($card->holder_id) ?? throw ValidationException::withMessages(['code' => __('This card is not known here. It may be an old card.')]);
            $result = $this->gate->arrive($student, $at, $this->access->membership($this->currentUser($request))?->id);

            return response()->json([
                'kind' => 'student',
                'name' => $student->fullName(),
                'label' => $result['section']->label(),
                'result' => $result['already'] ? 'already' : (string) $result['status']->counts_as,
                'status' => $result['status']->name,
                'time' => $time,
            ]);
        }

        if (! $this->features->enabled('attendance.staff', $school)) {
            throw ValidationException::withMessages(['code' => __('Staff check-in is not on for this school.')]);
        }

        $membership = Membership::query()->with('user')->find($card->holder_id) ?? throw ValidationException::withMessages(['code' => __('This card is not known here. It may be an old card.')]);

        return response()->json([
            'kind' => 'staff',
            'name' => $membership->user?->name,
            'label' => null,
            'result' => $this->staff->scan($membership, $at),
            'status' => null,
            'time' => $time,
        ]);
    }
}
