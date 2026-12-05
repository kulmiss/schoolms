<?php

declare(strict_types=1);

namespace Modules\Attendance\Http\Controllers;

use App\Features\Features;
use App\Http\Controllers\Controller;
use App\Models\StoredFile;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Academic\Models\Section;
use Modules\Attendance\AttendanceBook;
use Modules\Attendance\AttendanceSheet;
use Modules\Attendance\Cards;
use Modules\Attendance\Models\AttendanceCard;
use Modules\Attendance\Models\AttendanceStatus;
use Modules\Attendance\Statuses;
use Modules\Calendar\SchoolCalendar;
use Modules\Students\Models\Student;
use Modules\Timetable\Models\TimetableEntry;

/**
 * The attendance list of a section on a day (or in one lesson): read it and save it.
 */
final class SheetController extends Controller
{
    public function __construct(
        private readonly AttendanceBook $book,
        private readonly SchoolCalendar $calendar,
        private readonly Statuses $statuses,
        private readonly Cards $cards,
        private readonly CurrentSchool $context,
        private readonly Features $features,
    ) {}

    /** The sections this person may see, for the class picker. */
    public function sections(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);

        return response()->json([
            'mode' => $this->book->mode(),
            'today' => $this->calendar->today(),
            'data' => Section::query()->with('schoolClass')->get()
                ->filter(fn (Section $s): bool => $this->book->canSee($user, $s))
                ->sortBy(fn (Section $s): string => sprintf('%08d %s', $s->schoolClass->sort ?? 0, $s->label()))
                ->map(fn (Section $s): array => ['id' => $s->ulid, 'label' => $s->label()])->values()->all(),
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        [$section, $date, $entry] = $this->target($request, $user);

        return response()->json($this->present($this->book->sheet($user, $section, $date, $entry)));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        [$section, $date, $entry] = $this->target($request, $user);
        $data = $request->validate([
            'client_id' => ['nullable', 'uuid'],
            // The version the person opened (0 = not taken yet); an older copy is refused.
            'base_version' => ['nullable', 'integer', 'min:0'],
            // When the phone kept the list without internet (Q22: it may arrive late).
            'saved_at' => ['nullable', 'date'],
            'marks' => ['present', 'array', 'max:200'],
            'marks.*.student' => ['required', 'string', 'distinct'],
            'marks.*.status' => ['required', 'string'],
            'marks.*.note' => ['nullable', 'string', 'max:200'],
        ]);

        $marks = [];

        foreach ((array) $data['marks'] as $mark) {
            $marks[(string) $mark['student']] = ['status' => (string) $mark['status'], 'note' => isset($mark['note']) ? (string) $mark['note'] : null];
        }

        $this->book->save($user, $section, $date, $entry, $marks, isset($data['client_id']) ? (string) $data['client_id'] : null,
            isset($data['base_version']) ? (int) $data['base_version'] : null,
            isset($data['saved_at']) ? CarbonImmutable::parse((string) $data['saved_at']) : null);

        return response()->json($this->present($this->book->sheet($user, $section, $date, $entry)));
    }

    /**
     * @return array{0: Section, 1: string, 2: TimetableEntry|null}
     */
    private function target(Request $request, User $user): array
    {
        $data = $request->validate([
            'section' => ['required', 'string'],
            'date' => ['required', 'date_format:Y-m-d'],
            'lesson' => ['nullable', 'string'],
        ]);

        $date = (string) $data['date'];
        $section = Section::query()->with('schoolClass')->where('ulid', $data['section'])->first() ?? abort(404);
        $entry = null;

        if (isset($data['lesson']) && $data['lesson'] !== '') {
            $entry = TimetableEntry::query()->with(['subject', 'period'])->where('ulid', $data['lesson'])->first() ?? abort(404);
        }

        if (! ($entry === null ? $this->book->canSee($user, $section) : $this->book->canSeeLesson($user, $section, $entry, $date))) {
            abort(404);
        }

        return [$section, $date, $entry];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(AttendanceSheet $sheet): array
    {
        $session = $sheet->session;
        $photos = StoredFile::query()->whereIn('id', $sheet->students->pluck('photo_file_id')->filter())->pluck('ulid', 'id');
        $statusIds = AttendanceStatus::query()->pluck('ulid', 'id');
        // Card codes let a teacher's phone scan students, also offline (QR is Basic and Pro).
        $school = $this->context->get();
        $codes = $sheet->closed === null && $sheet->locked === null && $school !== null && $this->features->enabled('attendance.qr', $school)
            ? $this->cards->codesFor('student', array_values(array_map(intval(...), $sheet->students->pluck('id')->all())))
            : collect();

        return [
            'mode' => $sheet->mode,
            'date' => $sheet->date,
            'today' => $this->calendar->today(),
            'closed' => $sheet->closed,
            'holiday' => $sheet->closed === 'holiday' ? $this->calendar->holidayOn($sheet->date, $sheet->section->branch_id)?->name : null,
            'locked' => $sheet->locked,
            'section' => ['id' => $sheet->section->ulid, 'label' => $sheet->section->label()],
            'lesson' => $sheet->entry === null ? null : [
                'id' => $sheet->entry->ulid,
                'subject' => $sheet->entry->subject?->name,
                'period' => $sheet->entry->period?->name,
                'starts_at' => $sheet->entry->period?->starts_at,
                'ends_at' => $sheet->entry->period?->ends_at,
            ],
            // A list with only gate scans (version 0) is not taken yet: the scanned marks show below.
            'taken' => $session === null || $session->version === 0 ? null : [
                'version' => $session->version,
                'at' => $session->created_at->toIso8601String(),
                'changed_at' => $session->updated_at->toIso8601String(),
                // Saved on a phone without internet on its day, received later (Q22).
                'sent_late' => $session->phone_saved_at?->toIso8601String(),
                'counts' => $this->book->counts($session),
            ],
            'statuses' => $this->statuses->all()->where('is_active', true)->values()->map(fn (AttendanceStatus $s): array => StatusController::present($s))->all(),
            'students' => $sheet->students->map(function (Student $student) use ($sheet, $photos, $statusIds, $codes): array {
                $record = $sheet->records->get($student->id);

                return [
                    'id' => $student->ulid,
                    'name' => $student->fullName(),
                    'number' => $student->student_no,
                    'photo' => $student->photo_file_id === null ? null : $photos->get($student->photo_file_id),
                    'mark' => $record === null ? null : ['status' => $statusIds->get($record->status_id), 'note' => $record->note],
                    'qr' => $codes->has($student->id) ? AttendanceCard::PREFIX.$codes->get($student->id) : null,
                ];
            })->values()->all(),
        ];
    }
}
