<?php

declare(strict_types=1);

namespace Modules\Timetable;

use App\Access\Access;
use App\Models\Membership;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Timetable\Models\BellSchedule;
use Modules\Timetable\Models\Period;
use Modules\Timetable\Models\TeacherUnavailability;
use Modules\Timetable\Models\TimetableEntry;
use Modules\Timetable\Models\TimetableSetting;

/**
 * The rules for one lesson (D67).
 *
 * Errors (the lesson is refused):
 * - the day is not a school day, or the period is not part of that day's bell schedule, or is a break;
 * - the class does not have the subject;
 * - the teacher already teaches somewhere else at that time;
 * - the section already has a lesson then (two ELECTIVES may run side by side for different groups).
 *
 * Warnings (the lesson is saved, the screen shows them):
 * - the teacher is not assigned to teach this section/subject;
 * - the subject has more lessons per week than the class plan says.
 */
final class Clashes
{
    public function __construct(private readonly Access $access) {}

    /**
     * @return array{errors: array<string, string>, warnings: list<string>}
     */
    public function check(
        int $yearId,
        Section $section,
        int $weekday,
        Period $period,
        int $subjectId,
        ?Membership $teacher,
        ?int $ignoreEntryId = null,
    ): array {
        $errors = [];
        $warnings = [];

        $schedule = self::scheduleFor($weekday);

        if ($schedule === null) {
            $errors['weekday'] = (string) __('This day has no bell schedule (or it is not a school day).');
        } elseif ($period->bell_schedule_id !== $schedule->id) {
            $errors['period'] = (string) __('This period is not part of the bell schedule of that day.');
        } elseif ($period->is_break) {
            $errors['period'] = (string) __('This is a break, not a lesson.');
        }

        $plan = ClassSubject::query()->where('class_id', $section->class_id)->where('subject_id', $subjectId)->first();

        if ($plan === null) {
            $errors['subject'] = (string) __('This class does not have this subject.');
        }

        if ($errors !== []) {
            return ['errors' => $errors, 'warnings' => []];
        }

        $sameSlot = TimetableEntry::query()->with('subject')
            ->where('academic_year_id', $yearId)->where('weekday', $weekday)->where('period_id', $period->id)
            ->when($ignoreEntryId !== null, fn ($q) => $q->whereKeyNot($ignoreEntryId));

        // The section at that time.
        $others = (clone $sameSlot)->where('section_id', $section->id)->get();

        if ($others->isNotEmpty()) {
            $electives = ClassSubject::query()->where('class_id', $section->class_id)->where('is_elective', true)->pluck('subject_id')->all();
            $allElective = $plan?->is_elective === true
                && $others->every(fn (TimetableEntry $e): bool => in_array($e->subject_id, $electives, true) && $e->subject_id !== $subjectId);

            if (! $allElective) {
                $errors['period'] = (string) __(':section already has :subject at this time.', [
                    'section' => $section->label(),
                    'subject' => (string) $others->firstOrFail()->subject?->name,
                ]);
            }
        }

        if ($teacher !== null) {
            $teacher->loadMissing('user');

            if ($teacher->status !== Membership::STATUS_ACTIVE || $teacher->user === null || ! $this->access->isStaff($teacher->user)) {
                $errors['teacher'] = (string) __('Choose a staff member of this school.');
            } else {
                $busy = (clone $sameSlot)->with('section.schoolClass')->where('teacher_id', $teacher->id)->first();

                if ($busy !== null) {
                    $errors['teacher'] = (string) __(':name already teaches :section at this time.', [
                        'name' => (string) $teacher->user->name,
                        'section' => (string) $busy->section?->label(),
                    ]);
                } else {
                    if (! $this->assigned($teacher, $section, $subjectId)) {
                        $warnings[] = (string) __(':name is not assigned to teach this class.', ['name' => (string) $teacher->user->name]);
                    }

                    // The generator's rules, as warnings when lessons are placed by hand.
                    $off = TeacherUnavailability::query()->where('membership_id', $teacher->id)->where('weekday', $weekday)
                        ->where(fn ($q) => $q->whereNull('period_id')->orWhere('period_id', $period->id))->exists();

                    if ($off) {
                        $warnings[] = (string) __(':name cannot teach at this time (see the timetable rules).', ['name' => (string) $teacher->user->name]);
                    }

                    $maxDay = TimetableSetting::query()->value('teacher_max_per_day');
                    $today = TimetableEntry::query()->where('academic_year_id', $yearId)->where('teacher_id', $teacher->id)->where('weekday', $weekday)
                        ->when($ignoreEntryId !== null, fn ($q) => $q->whereKeyNot($ignoreEntryId))->count() + 1;

                    if ($maxDay !== null && $today > (int) $maxDay) {
                        $warnings[] = (string) __(':name would teach :count lessons that day (the rule says :max).', ['name' => (string) $teacher->user->name, 'count' => (string) $today, 'max' => (string) $maxDay]);
                    }
                }
            }
        }

        $perWeek = $plan?->periods_per_week;

        if ($perWeek !== null && $perWeek > 0) {
            $count = TimetableEntry::query()->where('academic_year_id', $yearId)->where('section_id', $section->id)
                ->where('subject_id', $subjectId)
                ->when($ignoreEntryId !== null, fn ($q) => $q->whereKeyNot($ignoreEntryId))
                ->count() + 1;

            if ($count > $perWeek) {
                $warnings[] = (string) __('This makes :count lessons a week; the class plan says :plan.', ['count' => (string) $count, 'plan' => (string) $perWeek]);
            }
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /** The bell schedule used on a school day (null = not a school day, or no schedule yet). */
    public static function scheduleFor(int $weekday): ?BellSchedule
    {
        return BellSchedule::query()->get()->first(fn (BellSchedule $s): bool => in_array($weekday, $s->weekdays, true));
    }

    /** Class teacher of the section, or assigned to it (all subjects or this subject). */
    public function assigned(Membership $teacher, Section $section, int $subjectId): bool
    {
        return $section->class_teacher_id === $teacher->id
            || TeacherAssignment::query()->where('membership_id', $teacher->id)->where('section_id', $section->id)
                ->where(fn ($q) => $q->whereNull('subject_id')->orWhere('subject_id', $subjectId))->exists();
    }
}
