<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Attendance\Cards;
use Modules\Attendance\Models\AttendanceCard;
use Modules\Calendar\SchoolCalendar;
use Modules\Staff\Models\StaffProfile;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * QR cards to print: a class's students, or the staff; a new code for a lost card.
 */
final class CardController extends Controller
{
    public function __construct(
        private readonly Cards $cards,
        private readonly SchoolCalendar $calendar,
    ) {}

    public function students(Request $request): JsonResponse
    {
        $ulid = (string) $request->validate(['section' => ['required', 'string']])['section'];
        $section = Section::query()->with('schoolClass')->where('ulid', $ulid)->first() ?? abort(404);
        $today = $this->calendar->today();
        $year = AcademicYear::query()->where('is_current', true)->first();
        $ids = $year === null ? collect() : Enrollment::query()->where('section_id', $section->id)->where('academic_year_id', $year->id)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))->pluck('student_id');
        $students = Student::query()->whereIn('id', $ids)->where('status', 'active')->orderBy('last_name')->orderBy('first_name')->get();
        $codes = $this->cards->codesFor('student', array_values(array_map(intval(...), $students->pluck('id')->all())));

        return response()->json([
            'section' => ['id' => $section->ulid, 'label' => $section->label()],
            'data' => $students->map(fn (Student $s): array => [
                'id' => $s->ulid,
                'name' => $s->fullName(),
                'number' => $s->student_no,
                'qr' => AttendanceCard::PREFIX.$codes[$s->id],
            ])->values()->all(),
        ]);
    }

    public function staff(): JsonResponse
    {
        $members = Membership::query()->with('user')->where('status', Membership::STATUS_ACTIVE)
            ->whereIn('id', StaffProfile::query()->select('membership_id'))->get()
            ->sortBy(fn (Membership $m): string => (string) $m->user?->name)->values();
        $codes = $this->cards->codesFor('staff', array_values(array_map(intval(...), $members->pluck('id')->all())));

        return response()->json(['data' => $members->map(fn (Membership $m): array => [
            'id' => $m->ulid,
            'name' => $m->user?->name,
            'qr' => AttendanceCard::PREFIX.$codes[$m->id],
        ])->all()]);
    }

    public function renew(Request $request): JsonResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(['student', 'staff'])], 'id' => ['required', 'string']]);
        $holder = $data['type'] === 'student'
            ? Student::query()->where('ulid', $data['id'])->first()
            : Membership::query()->where('ulid', $data['id'])->first();

        return response()->json(['qr' => AttendanceCard::PREFIX.$this->cards->renew((string) $data['type'], ($holder ?? abort(404))->id)]);
    }
}
