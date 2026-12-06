<?php

declare(strict_types=1);

namespace Modules\Attendance;

use App\Access\Access;
use App\Activity\ActivityLog;
use App\Features\Features;
use App\Models\User;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Attendance\Models\AttendanceAlert;
use Modules\Attendance\Models\AttendanceRecord;
use Modules\Attendance\Models\AttendanceSession;
use Modules\Attendance\Models\AttendanceStatus;
use Modules\Calendar\SchoolCalendar;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Students\StudentScope;
use Modules\Timetable\Models\Substitution;
use Modules\Timetable\Models\TimetableEntry;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The rules of attendance: which days are open, who may take or change it (D74),
 * which students are on the list, and saving it (with parent alerts, D73).
 */
final class AttendanceBook
{
    /** Q22/D78: how many days after its day a list saved offline may still arrive. */
    public const SENT_LATE_DAYS = 3;

    /** A phone clock may run a little fast. */
    private const PHONE_CLOCK_SLACK_MINUTES = 10;

    public function __construct(
        private readonly Access $access,
        private readonly ActivityLog $activity,
        private readonly CurrentSchool $context,
        private readonly Features $features,
        private readonly SchoolCalendar $calendar,
        private readonly SchoolSettings $settings,
        private readonly Statuses $statuses,
        private readonly StudentScope $scope,
    ) {}

    /** "daily" or "period". Per lesson needs the timetable; without it the school takes it daily. */
    public function mode(): string
    {
        $school = $this->context->get();

        return $this->settings->get('attendance.mode') === 'period' && $school !== null && $this->features->enabled('timetable', $school)
            ? 'period'
            : 'daily';
    }

    public function canSee(User $user, Section $section): bool
    {
        return $this->access->can($user, 'attendance.manage', $section->branch_id)
            || ($this->access->can($user, 'attendance.view', $section->branch_id)
                && ($this->scope->seesAll($user) || in_array($section->id, $this->scope->sectionIds($user), true)));
    }

    /** The list of one lesson: also its teacher, or the teacher covering it that day. */
    public function canSeeLesson(User $user, Section $section, TimetableEntry $entry, string $date): bool
    {
        if ($this->canSee($user, $section)) {
            return true;
        }

        $membership = $this->access->membership($user);

        return $membership !== null && $entry->section_id === $section->id
            && $this->access->can($user, 'attendance.take', $section->branch_id)
            && $this->teachesLesson($membership->id, $entry, $date);
    }

    /**
     * Everything the attendance page needs for one section on one day (or one lesson).
     */
    public function sheet(User $user, Section $section, string $date, ?TimetableEntry $entry): AttendanceSheet
    {
        $mode = $this->mode();
        $year = AcademicYear::query()->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->first();
        $closed = $this->closedReason($section, $date, $year, $mode, $entry);
        $session = $closed === null && $year !== null
            ? AttendanceSession::query()->where('section_id', $section->id)->where('on_date', $date)->where('slot', $this->slot($entry))->first()
            : null;
        $students = $closed === null && $year !== null ? $this->students($section, $year, $date) : collect();
        $locked = $closed === null && $year !== null ? $this->lockedReason($user, $section, $date, $year, $mode, $entry) : null;

        return new AttendanceSheet(
            section: $section,
            mode: $mode,
            date: $date,
            closed: $closed,
            locked: $locked,
            year: $year,
            session: $session,
            students: $students,
            records: $session === null ? collect() : AttendanceRecord::query()->where('attendance_session_id', $session->id)->get()->keyBy('student_id'),
            entry: $entry,
        );
    }

    /**
     * Saves the marks of every student on the list. Sending the same offline save twice
     * (same client id) saves it once. With $baseVersion (the version the person opened;
     * 0 = it was not taken yet) a save made on an older copy is refused, never silently
     * written over someone else's change.
     *
     * $phoneSavedAt: when the phone kept the list because there was no internet. Q22/D78:
     * a teacher's list saved on its own day may still arrive up to 3 days later ("sent late"),
     * only if nobody changed the list since (the office's changes always win).
     *
     * @param  array<string, array{status: string, note?: string|null}>  $marks  student id => mark
     */
    public function save(User $user, Section $section, string $date, ?TimetableEntry $entry, array $marks, ?string $clientUuid, ?int $baseVersion = null, ?CarbonImmutable $phoneSavedAt = null): AttendanceSession
    {
        if ($clientUuid !== null) {
            $replay = AttendanceSession::query()->where('client_uuid', $clientUuid)->first();

            if ($replay !== null) {
                if ($replay->section_id !== $section->id || $replay->on_date->toDateString() !== $date || $replay->slot !== $this->slot($entry)) {
                    throw ValidationException::withMessages(['client_id' => __('This save was already used for another list.')]);
                }

                return $replay;
            }
        }

        $sheet = $this->sheet($user, $section, $date, $entry);

        if ($sheet->closed !== null || $sheet->year === null) {
            throw ValidationException::withMessages(['date' => __('Attendance cannot be taken on this day.')]);
        }

        $late = $sheet->locked === 'only_today' && $phoneSavedAt !== null;

        if ($late) {
            $this->checkSentLate($date, $phoneSavedAt, $clientUuid, $baseVersion);
        } elseif ($sheet->locked !== null) {
            throw new HttpException(403, $sheet->locked === 'only_today'
                ? (string) __('Only the office can change attendance after the day. Ask the principal or the registrar.')
                : (string) __('You cannot take attendance for this class.'));
        }

        $students = $sheet->students->keyBy('ulid');

        if (array_diff(array_keys($marks), $students->keys()->all()) !== [] || count($marks) !== $students->count()) {
            throw ValidationException::withMessages(['marks' => __('The class list has changed. Reload the page and try again.')]);
        }

        $statuses = $this->statuses->all()->where('is_active', true)->keyBy('ulid');

        foreach ($marks as $mark) {
            if (! $statuses->has($mark['status'])) {
                throw ValidationException::withMessages(['marks' => __('Choose a mark from the list.')]);
            }
        }

        $year = $sheet->year;
        $membership = $this->access->membership($user);

        try {
            return DB::transaction(function () use ($section, $date, $entry, $marks, $clientUuid, $baseVersion, $students, $statuses, $year, $membership, $late, $phoneSavedAt): AttendanceSession {
                $session = AttendanceSession::query()->where('section_id', $section->id)->where('on_date', $date)
                    ->where('slot', $this->slot($entry))->lockForUpdate()->first();
                $isNew = $session === null;
                // A list made by gate scans only is "taken" the first time the teacher saves it.
                $firstSave = $isNew || $session->version === 0;

                if (! $isNew && $baseVersion !== null && $baseVersion !== $session->version) {
                    throw new ConflictHttpException((string) __('Someone changed this list after you opened it. Reload the page to see it.'));
                }

                $session = $this->activity->quietly(fn (): AttendanceSession => $session ?? AttendanceSession::query()->create([
                    'academic_year_id' => $year->id,
                    'section_id' => $section->id,
                    'on_date' => $date,
                    'slot' => $this->slot($entry),
                    'timetable_entry_id' => $entry?->id,
                    'subject_id' => $entry?->subject_id,
                    'taken_by' => $membership?->id,
                    'client_uuid' => $clientUuid,
                    'phone_saved_at' => $late ? $phoneSavedAt : null,
                ]));

                $old = AttendanceRecord::query()->where('attendance_session_id', $session->id)->get()->keyBy('student_id');
                $changed = 0;
                $touched = false;

                foreach ($marks as $studentUlid => $mark) {
                    /** @var Student $student */
                    $student = $students->get($studentUlid);
                    /** @var AttendanceStatus $status */
                    $status = $statuses->get($mark['status']);
                    $note = isset($mark['note']) && trim($mark['note']) !== '' ? trim($mark['note']) : null;
                    $record = $old->get($student->id);

                    if ($record === null) {
                        $touched = true;
                        $record = AttendanceRecord::query()->create([
                            'attendance_session_id' => $session->id, 'student_id' => $student->id,
                            'status_id' => $status->id, 'on_date' => $date, 'note' => $note,
                        ]);
                    } elseif ($record->status_id !== $status->id || $record->note !== $note) {
                        $touched = true;
                        $changed += $record->status_id !== $status->id ? 1 : 0;
                        $record->update(['status_id' => $status->id, 'note' => $note]);
                    }

                    $this->syncAlert($record, $status);
                }

                // Students no longer on the list (they left the class) lose their mark for this day.
                $touched = AttendanceRecord::query()->where('attendance_session_id', $session->id)
                    ->whereNotIn('student_id', $students->pluck('id'))->delete() > 0 || $touched;

                if (! $firstSave && ! $touched) {
                    return $session;
                }

                if (! $isNew) {
                    $this->activity->quietly(fn () => $session->update(['updated_by' => $membership?->id, 'version' => $session->version + 1]
                        + ($session->version === 0 ? ['taken_by' => $membership?->id] : [])
                        + ($late ? ['phone_saved_at' => $phoneSavedAt] : [])));
                }

                $counts = $this->counts($session);
                $changes = $firstSave ? array_map(fn (int $n): array => ['new' => $n], $counts) : ['marks_changed' => ['new' => $changed]];
                $this->activity->record($firstSave ? 'attendance.taken' : 'attendance.changed', ['type' => 'attendance', 'id' => $session->ulid, 'label' => $session->activityLabel()],
                    $changes + ($late ? ['sent_late' => ['new' => $phoneSavedAt->setTimezone($this->calendar->timezone())->format('Y-m-d H:i')]] : []));

                return $session;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException((string) __('Someone saved this list at the same time. Reload the page to see it.'));
        }
    }

    /**
     * How many students got each kind of mark (present, absent, late, excused).
     *
     * @return array<string, int>
     */
    public function counts(AttendanceSession $session): array
    {
        return $this->countsFor(collect([$session]))[$session->id];
    }

    /**
     * The counts of many lists in one database question (for overviews of the whole school).
     *
     * @param  Collection<int, AttendanceSession>  $sessions
     * @return array<int, array<string, int>> session id => counts
     */
    public function countsFor(Collection $sessions): array
    {
        $empty = array_fill_keys(AttendanceStatus::KINDS, 0);
        $counts = array_fill_keys($sessions->pluck('id')->all(), $empty);

        if ($counts === []) {
            return [];
        }

        $kinds = $this->statuses->byId()->map(fn (AttendanceStatus $s): string => $s->counts_as);
        $rows = AttendanceRecord::query()
            ->whereIn('attendance_session_id', array_keys($counts))
            ->selectRaw('attendance_session_id, status_id, count(*) as n')
            ->groupBy('attendance_session_id', 'status_id')
            ->toBase()->get();

        foreach ($rows as $row) {
            $counts[(int) $row->attendance_session_id][(string) $kinds->get((int) $row->status_id)] += (int) $row->n;
        }

        return $counts;
    }

    /**
     * Q22/D78: a list kept on the phone may arrive after its day only when the phone saved it
     * on that day (school time), at most 3 days ago, as one offline save (client id) made on a
     * known version. Whether someone changed the list since is checked when saving (409).
     */
    private function checkSentLate(string $date, CarbonImmutable $phoneSavedAt, ?string $clientUuid, ?int $baseVersion): void
    {
        $timezone = $this->calendar->timezone();
        $now = CarbonImmutable::now($timezone);
        $savedOn = $phoneSavedAt->setTimezone($timezone)->toDateString();

        if ($clientUuid === null || $baseVersion === null) {
            throw new HttpException(403, (string) __('Only the office can change attendance after the day. Ask the principal or the registrar.'));
        }

        if ($phoneSavedAt->greaterThan($now->addMinutes(self::PHONE_CLOCK_SLACK_MINUTES))) {
            throw new HttpException(403, (string) __('The phone\'s clock is wrong (the save is in the future). Ask the office to enter this list.'));
        }

        if ($savedOn !== $date) {
            throw new HttpException(403, (string) __('This list was not saved on the phone on its own day. Ask the office to enter it.'));
        }

        if (CarbonImmutable::parse($date, $timezone)->addDays(self::SENT_LATE_DAYS)->toDateString() < $now->toDateString()) {
            throw new HttpException(403, (string) __('This list was sent more than :days days late. Ask the office to enter it.', ['days' => self::SENT_LATE_DAYS]));
        }
    }

    /** Lesson attendance is kept per period; daily attendance uses slot 0. */
    private function slot(?TimetableEntry $entry): int
    {
        return $entry === null ? 0 : $entry->period_id;
    }

    private function closedReason(Section $section, string $date, ?AcademicYear $year, string $mode, ?TimetableEntry $entry): ?string
    {
        return match (true) {
            $year === null => 'no_year',
            $date > $this->calendar->today() => 'future',
            $this->calendar->isWeekend($date) => 'weekend',
            $this->calendar->holidayOn($date, $section->branch_id) !== null => 'holiday',
            $mode === 'daily' && $entry !== null, $mode === 'period' && $entry === null => 'wrong_mode',
            $entry !== null && ($entry->section_id !== $section->id || $entry->academic_year_id !== $year->id
                || $entry->weekday !== Carbon::parse($date)->dayOfWeek) => 'wrong_lesson',
            $entry !== null && Substitution::query()->where('timetable_entry_id', $entry->id)->where('on_date', $date)->whereNull('substitute_id')->exists() => 'cancelled',
            default => null,
        };
    }

    private function lockedReason(User $user, Section $section, string $date, AcademicYear $year, string $mode, ?TimetableEntry $entry): ?string
    {
        if ($year->archived_at !== null) {
            return 'archived';
        }

        if ($this->access->can($user, 'attendance.manage', $section->branch_id)) {
            return null;
        }

        $membership = $this->access->membership($user);

        if ($membership === null || ! $this->access->can($user, 'attendance.take', $section->branch_id)) {
            return 'not_yours';
        }

        $mine = $mode === 'daily'
            ? $section->class_teacher_id === $membership->id
            : $entry !== null && $this->teachesLesson($membership->id, $entry, $date);

        if (! $mine) {
            return 'not_yours';
        }

        // D74: the teacher may take and fix it on the day; after that only the office.
        return $date === $this->calendar->today() ? null : 'only_today';
    }

    /** The lesson's own teacher, unless someone else covers it that day; or the cover teacher. */
    private function teachesLesson(int $membershipId, TimetableEntry $entry, string $date): bool
    {
        $cover = Substitution::query()->where('timetable_entry_id', $entry->id)->where('on_date', $date)->first();

        return $cover === null ? $entry->teacher_id === $membershipId : $cover->substitute_id === $membershipId;
    }

    /**
     * Students in the section on that day, by name.
     *
     * @return Collection<int, Student>
     */
    private function students(Section $section, AcademicYear $year, string $date): Collection
    {
        $ids = Enrollment::query()->where('section_id', $section->id)->where('academic_year_id', $year->id)
            ->where('starts_on', '<=', $date)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $date))
            ->pluck('student_id');

        return Student::query()->whereIn('id', $ids)->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get()->values();
    }

    /** Absent and late marks wait as alerts for the parents; a corrected mark removes an unsent alert. */
    private function syncAlert(AttendanceRecord $record, AttendanceStatus $status): void
    {
        $kind = in_array($status->counts_as, ['absent', 'late'], true) ? $status->counts_as : null;
        $alert = AttendanceAlert::query()->where('attendance_record_id', $record->id)->first();

        if ($alert !== null && $alert->sent_at !== null) {
            return;
        }

        if ($kind === null) {
            $alert?->delete();

            return;
        }

        if ($alert === null) {
            AttendanceAlert::query()->create(['attendance_record_id' => $record->id, 'student_id' => $record->student_id, 'kind' => $kind, 'on_date' => $record->on_date->toDateString()]);
        } elseif ($alert->kind !== $kind) {
            $alert->update(['kind' => $kind]);
        }
    }
}
