<?php

declare(strict_types=1);

namespace Modules\Diary;

use App\Access\Access;
use App\Models\School;
use App\Models\User;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Teaching;
use Modules\Diary\Models\DiaryEntry;
use Modules\Students\Enrollments;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentSubject;
use Modules\Timetable\Models\TimetableEntry;

/** Class diary: teachers write what was taught; families see it where the class allows (D160). */
final class DiaryBook
{
    /** How far back a teacher may still write (days). */
    public const DAYS_BACK = 60;

    public function __construct(
        private readonly Access $access,
        private readonly Teaching $teaching,
        private readonly SchoolSettings $settings,
        private readonly CurrentSchool $context,
    ) {}

    public function manages(User $user): bool
    {
        return $this->access->can($user, 'diary.manage');
    }

    public function membershipOf(User $user): ?int
    {
        return $this->access->membership($user)?->id;
    }

    /**
     * Sections this person writes for (managers: all).
     *
     * @return list<int>|null null = every section
     */
    public function sectionScope(User $user): ?array
    {
        return $this->manages($user) ? null : $this->teaching->sectionsOf($this->membershipOf($user));
    }

    /**
     * Writes one entry. From a lesson of the timetable (its section, subject and period), or a section and subject chosen.
     *
     * @param  array{lesson: string|null, section: string|null, subject: string|null, on_date: string, taught: string}  $data
     */
    public function write(User $user, array $data): DiaryEntry
    {
        $membership = $this->membershipOf($user) ?? abort(403);
        $label = null;

        if ($data['lesson'] !== null) {
            $entry = TimetableEntry::query()->with('period')->where('ulid', $data['lesson'])->first()
                ?? throw ValidationException::withMessages(['lesson' => __('This lesson cannot be found.')]);
            $section = Section::query()->findOrFail($entry->section_id);
            $subject = Subject::query()->find($entry->subject_id);
            $label = $entry->period === null ? null : mb_substr($entry->period->name.' '.$entry->period->starts_at.'–'.$entry->period->ends_at, 0, 60);
        } else {
            $section = Section::query()->where('ulid', (string) $data['section'])->first()
                ?? throw ValidationException::withMessages(['section' => __('This class cannot be found.')]);
            $subject = $data['subject'] === null ? null : (Subject::query()->where('ulid', $data['subject'])->first()
                ?? throw ValidationException::withMessages(['subject' => __('This subject cannot be found.')]));
        }

        if (! $this->manages($user) && ! $this->teaching->teaches($membership, $section, $subject?->id)) {
            throw ValidationException::withMessages(['section' => __('You may only write the diary of what you teach.')]);
        }

        if ($subject !== null && ! ClassSubject::query()->where('class_id', $section->class_id)->where('subject_id', $subject->id)->exists()) {
            throw ValidationException::withMessages(['subject' => __('This class does not have this subject.')]);
        }

        $this->checkDay($data['on_date']);

        return DiaryEntry::query()->create(['membership_id' => $membership, 'section_id' => $section->id, 'subject_id' => $subject?->id,
            'on_date' => $data['on_date'], 'lesson' => $label, 'taught' => $data['taught']]);
    }

    public function change(DiaryEntry $entry, string $taught): DiaryEntry
    {
        $entry->update(['taught' => $taught]);

        return $entry;
    }

    public function mayChange(User $user, DiaryEntry $entry): bool
    {
        return $entry->membership_id === $this->membershipOf($user) || $this->manages($user);
    }

    /**
     * Classes whose diary families see (ulids).
     *
     * @return list<string>
     */
    public function visibleClasses(): array
    {
        $value = $this->settings->get('diary.visible_classes');

        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }

    /**
     * @param  list<string>  $classUlids
     */
    public function setVisibleClasses(array $classUlids): void
    {
        $known = SchoolClass::query()->whereIn('ulid', $classUlids)->pluck('ulid')->all();
        count($known) === count(array_unique($classUlids)) || throw ValidationException::withMessages(['classes' => __('One of the classes cannot be found.')]);
        $this->settings->update(['diary.visible_classes' => array_values($known)]);
    }

    /**
     * The diary a family sees: the student's section now, the last 30 days, without electives they do not take.
     * Empty when the class does not show its diary.
     *
     * @return Collection<int, DiaryEntry>|null null = this class does not show its diary
     */
    public function forStudent(Student $student): ?Collection
    {
        $year = Enrollments::currentYear();
        $section = $year === null ? null : Section::query()->with('schoolClass')->whereKey(Enrollment::query()->where('student_id', $student->id)
            ->where('academic_year_id', $year->id)->whereNull('ends_on')->value('section_id'))->first();

        if ($year === null || $section === null || ! in_array((string) $section->schoolClass?->ulid, $this->visibleClasses(), true)) {
            return null;
        }

        $electives = ClassSubject::query()->where('class_id', $section->class_id)->where('is_elective', true)->pluck('subject_id')->map(intval(...))->all();
        $taken = StudentSubject::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)->pluck('subject_id')->map(intval(...))->all();
        $skip = array_values(array_diff($electives, $taken));
        $from = CarbonImmutable::now($this->school()->timezone)->subDays(30)->toDateString();

        return DiaryEntry::query()->with('subject')->where('section_id', $section->id)->where('on_date', '>=', $from)
            ->when($skip !== [], fn ($q) => $q->where(fn ($w) => $w->whereNull('subject_id')->orWhereNotIn('subject_id', $skip)))
            ->orderByDesc('on_date')->orderByDesc('id')->get();
    }

    private function checkDay(string $day): void
    {
        $today = CarbonImmutable::now($this->school()->timezone)->toDateString();

        if ($day > $today || $day < CarbonImmutable::parse($today)->subDays(self::DAYS_BACK)->toDateString()) {
            throw ValidationException::withMessages(['on_date' => __('The day must be from :days days ago to today.', ['days' => self::DAYS_BACK])]);
        }
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
