<?php

declare(strict_types=1);

namespace Modules\Homework;

use App\Access\Access;
use App\Files\PrivateFiles;
use App\Models\School;
use App\Models\User;
use App\Notify\Message;
use App\Notify\Notifier;
use App\Schools\SchoolDates;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Academic\Teaching;
use Modules\Homework\Models\Homework;
use Modules\Students\Enrollments;
use Modules\Students\Families;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentSubject;

/**
 * Homework (D138–D140). A teacher posts for the sections and subjects they teach (class teachers:
 * any subject of their section); homework.manage posts for any class. Students of the section
 * (without electives they do not take) and their parents are told when it is posted, and on the
 * day before it is due, at the school's reminder hour.
 */
final class HomeworkBook
{
    public const POSTED_PARENT = 'homework.posted_parent';

    public const POSTED_STUDENT = 'homework.posted_student';

    public const DUE_PARENT = 'homework.due_parent';

    public const DUE_STUDENT = 'homework.due_student';

    /** Due at most this many days ahead. */
    public const DAYS_AHEAD = 180;

    public function __construct(
        private readonly Access $access,
        private readonly Teaching $teaching,
        private readonly Families $families,
        private readonly Notifier $notifier,
        private readonly PrivateFiles $files,
        private readonly SchoolSettings $settings,
        private readonly CurrentSchool $context,
    ) {}

    public function manages(User $user): bool
    {
        return $this->access->can($user, 'homework.manage');
    }

    /** May this person post homework for this section (and subject)? */
    public function mayPost(User $user, Section $section, ?Subject $subject): bool
    {
        if ($this->manages($user)) {
            return true;
        }

        $membership = $this->access->membership($user)?->id;

        if ($membership === null || ! $this->access->can($user, 'homework.post')) {
            return false;
        }

        // A class teacher: any subject of the section.
        if ($section->class_teacher_id === $membership) {
            return true;
        }

        return TeacherAssignment::query()->where('membership_id', $membership)->where('section_id', $section->id)
            ->when($subject !== null, fn ($q) => $q->where(fn ($s) => $s->whereNull('subject_id')->orWhere('subject_id', $subject?->id)))
            ->exists();
    }

    /**
     * Sections this person may post for, each with the subjects allowed.
     *
     * @return Collection<int, array{section: Section, subjects: Collection<int, Subject>}>
     */
    public function options(User $user): Collection
    {
        $sections = $this->manages($user)
            ? Section::query()->with('schoolClass')->get()
            : Section::query()->with('schoolClass')->whereIn('id', $this->teaching->sectionsOf($this->access->membership($user)?->id))->get();
        $plan = ClassSubject::query()->with('subject')->whereIn('class_id', $sections->pluck('class_id')->unique())->get()->groupBy('class_id');

        return $sections->sortBy(fn (Section $s): string => $s->label())->values()
            ->map(fn (Section $s): array => ['section' => $s, 'subjects' => ($plan->get($s->class_id) ?? collect())
                ->map(fn (ClassSubject $cs): ?Subject => $cs->subject)->filter()
                ->filter(fn (Subject $subject): bool => $this->mayPost($user, $s, $subject))->sortBy('name')->values()]);
    }

    /**
     * @param  array{sections: list<string>, subject: string|null, title: string, details: string|null, due_on: string}  $data
     * @return list<Homework>
     */
    public function post(User $user, array $data, ?UploadedFile $file): array
    {
        $school = $this->school();
        $today = CarbonImmutable::now($school->timezone)->toDateString();
        $subject = $data['subject'] === null ? null : (Subject::query()->where('ulid', $data['subject'])->first()
            ?? throw ValidationException::withMessages(['subject' => __('This subject cannot be found.')]));
        $sections = Section::query()->whereIn('ulid', $data['sections'])->get();

        if ($sections->count() !== count(array_unique($data['sections']))) {
            throw ValidationException::withMessages(['sections' => __('One of the classes cannot be found.')]);
        }

        foreach ($sections as $section) {
            $this->mayPost($user, $section, $subject) || throw ValidationException::withMessages(['sections' => __('You may only post homework for what you teach.')]);
        }

        if ($data['due_on'] < $today || $data['due_on'] > CarbonImmutable::parse($today)->addDays(self::DAYS_AHEAD)->toDateString()) {
            throw ValidationException::withMessages(['due_on' => __('The due day must be from today to six months ahead.')]);
        }

        return DB::transaction(function () use ($user, $data, $file, $subject, $sections, $today, $school): array {
            $stored = $file === null ? null : $this->files->storeDocument($file, 'homework', $user, 'file');
            $made = [];

            foreach ($sections as $section) {
                $homework = Homework::query()->create(['section_id' => $section->id, 'subject_id' => $subject?->id, 'title' => $data['title'],
                    'details' => $data['details'], 'set_on' => $today, 'due_on' => $data['due_on'], 'stored_file_id' => $stored?->id,
                    'posted_by' => $this->access->membership($user)?->id]);
                $this->tell($school, $homework, [self::POSTED_PARENT, self::POSTED_STUDENT], 'homework.notify.posted');
                $made[] = $homework;
            }

            return $made;
        });
    }

    /** May this person open this homework (staff of the section, its students and their parents)? */
    public function canSee(User $user, Homework $homework): bool
    {
        $membership = $this->access->membership($user)?->id;

        if ($this->manages($user) || ($membership !== null && $homework->posted_by === $membership)
            || in_array($homework->section_id, $this->teaching->sectionsOf($membership), true)) {
            return true;
        }

        $students = $this->studentsOf($homework);

        return array_intersect($students, $this->families->childrenOf($user->id)) !== []
            || in_array($this->families->selfStudentId($user->id), $students, true);
    }

    /** Staff who may delete it: who posted it, or homework.manage. */
    public function mayDelete(User $user, Homework $homework): bool
    {
        return $this->manages($user) || ($homework->posted_by !== null && $homework->posted_by === $this->access->membership($user)?->id);
    }

    /**
     * One student's homework: their section now, due from 30 days ago on, without electives they do not take.
     *
     * @return Collection<int, Homework>
     */
    public function forStudent(Student $student): Collection
    {
        $year = Enrollments::currentYear();
        $section = $year === null ? null
            : Enrollment::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)->whereNull('ends_on')->value('section_id');

        if ($year === null || $section === null) {
            return collect();
        }

        $from = CarbonImmutable::now($this->school()->timezone)->subDays(30)->toDateString();
        $skip = $this->electivesNotTaken($student->id, (int) $section, $year->id);

        return Homework::query()->with(['subject', 'section.schoolClass'])->where('section_id', $section)->whereRaw('date(due_on) >= ?', [$from])
            ->when($skip !== [], fn ($q) => $q->where(fn ($w) => $w->whereNull('subject_id')->orWhereNotIn('subject_id', $skip)))
            ->orderBy('due_on')->orderBy('id')->get();
    }

    /** Sends the day-before reminders of the current school, once, after the school's hour. Returns people told. */
    public function remindDueTomorrow(): int
    {
        $school = $this->school();
        $now = CarbonImmutable::now($school->timezone);

        if ($now->hour < $this->settings->int('homework.reminder_hour')) {
            return 0;
        }

        $tomorrow = $now->addDay()->toDateString();
        $told = 0;

        foreach (Homework::query()->whereRaw('date(due_on) = ?', [$tomorrow])->whereNull('reminded_at')->orderBy('id')->pluck('id') as $id) {
            $told += DB::transaction(function () use ($id, $school): int {
                // Claimed first: never twice, even when two runs meet.
                $homework = Homework::query()->whereKey($id)->whereNull('reminded_at')->lockForUpdate()->first();

                if ($homework === null) {
                    return 0;
                }

                $homework->update(['reminded_at' => now()]);

                return $this->tell($school, $homework, [self::DUE_PARENT, self::DUE_STUDENT], 'homework.notify.due');
            });
        }

        return $told;
    }

    /**
     * Students of the homework's section now, without those who do not take its (elective) subject.
     *
     * @return list<int>
     */
    public function studentsOf(Homework $homework): array
    {
        $year = Enrollments::currentYear();

        if ($year === null) {
            return [];
        }

        $students = Enrollment::query()->where('academic_year_id', $year->id)->where('section_id', $homework->section_id)->whereNull('ends_on')
            ->whereIn('student_id', Student::query()->select('id'))->pluck('student_id')->map(intval(...))->all();
        $section = Section::query()->find($homework->section_id);
        $elective = $homework->subject_id !== null && $section !== null
            && ClassSubject::query()->where('class_id', $section->class_id)->where('subject_id', $homework->subject_id)->where('is_elective', true)->exists();

        if (! $elective) {
            return array_values($students);
        }

        $taking = StudentSubject::query()->where('academic_year_id', $year->id)->where('subject_id', $homework->subject_id)
            ->pluck('student_id')->map(intval(...))->all();

        return array_values(array_intersect($students, $taking));
    }

    /**
     * @param  array{0: string, 1: string}  $types  parent type, student type
     */
    private function tell(School $school, Homework $homework, array $types, string $key): int
    {
        $students = $this->studentsOf($homework);
        $subject = $homework->subject_id === null ? null : Subject::query()->whereKey($homework->subject_id)->value('name');
        $message = Message::lang($subject === null ? "$key.title_plain" : "$key.title", "$key.body",
            ['subject' => (string) $subject, 'title' => $homework->title, 'date' => SchoolDates::day($school, $homework->due_on->toDateString())]);
        $selves = Student::query()->whereIn('id', $students)->whereNotNull('user_id')->pluck('user_id')->map(intval(...))->all();

        return $this->notifier->send($types[0], $this->families->parentsOf($students), $message)
            + $this->notifier->send($types[1], array_values($selves), $message);
    }

    /**
     * @return list<int> elective subject ids of the student's class that they do not take
     */
    private function electivesNotTaken(int $studentId, int $sectionId, int $yearId): array
    {
        $class = Section::query()->whereKey($sectionId)->value('class_id');
        $electives = ClassSubject::query()->where('class_id', $class)->where('is_elective', true)->pluck('subject_id')->map(intval(...))->all();
        $taken = StudentSubject::query()->where('student_id', $studentId)->where('academic_year_id', $yearId)->pluck('subject_id')->map(intval(...))->all();

        return array_values(array_diff($electives, $taken));
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
