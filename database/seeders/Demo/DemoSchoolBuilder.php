<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Access\DefaultRoles;
use App\Access\RoleManager;
use App\Activity\ActivityLog;
use App\Models\Membership;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\ClassSubject;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Academic\Models\Subject;
use Modules\Academic\Models\TeacherAssignment;
use Modules\Academic\Models\Term;
use Modules\Academic\SampleData;
use Modules\Staff\Models\StaffBankDetail;
use Modules\Staff\Models\StaffProfile;
use Modules\Students\Enrollments;
use Modules\Students\Models\Family;
use Modules\Students\Models\Guardian;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Modules\Students\Models\StudentMedical;
use Modules\Students\Models\StudentSubject;
use Modules\Students\StudentCreator;
use Modules\Timetable\Generator;
use Modules\Timetable\Models\BellSchedule;
use Modules\Timetable\Models\Period;
use Modules\Timetable\Models\Substitution;
use Modules\Timetable\Models\TimetableEntry;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Fills one demo school with realistic Phase 2 data: years and terms, classes, subjects,
 * teachers with staff records, families, students (current, moved up, left, finished),
 * medical notes, electives and a generated timetable.
 *
 * Runs inside the school (CurrentSchool) as its owner. The same profile and seed always
 * give the same school, so browser tests can rely on names and numbers.
 */
final class DemoSchoolBuilder
{
    /** Lessons a week a teacher gets at most when the demo shares out the work. */
    private const TEACHER_LOAD = 24;

    private const ADULT_LEVELS = ['language', 'computer', 'skills'];

    private const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'O+', 'O+', 'O+', 'O-'];

    private Randomizer $random;

    /** @var array{female: list<string>, male: list<string>, family: list<string>} */
    private array $names;

    private int $phones = 0;

    private string $phonePrefix = '';

    /** @var array<int, string> membership id → gender of the made-up teacher */
    private array $genders = [];

    private int $people = 0;

    /** @var list<DemoFamily> families that can still get a brother or sister */
    private array $openFamilies = [];

    public function __construct(
        private readonly RoleManager $roles,
        private readonly ActivityLog $activity,
        private readonly SchoolSettings $settings,
        private readonly StudentCreator $creator,
        private readonly Enrollments $enrollments,
        private readonly Generator $generator,
        private readonly DemoAttendance $attendance,
        private readonly DemoExams $exams,
        private readonly DemoPapers $papers,
        private readonly DemoFees $fees,
        private readonly DemoFinance $finance,
        private readonly DemoCommunication $communication,
        private readonly DemoStaffTools $staffTools,
        private readonly CurrentSchool $context,
    ) {}

    /**
     * @return array{students: int, teachers: int, lessons: int, attendance: array{sessions: int, records: int, staff_days: int}, exams: array{exams: int, marks: int, report_cards: int}, papers: int, fees: array{charges: int, payments: int}, communication: array{notices: int, homework: int, quizzes: int, behaviour: int, surveys: int, conversations: int}|null, staff_tools: array{leave: int, payslips: int, plans: int, diary: int}|null}
     */
    public function build(User $owner, DemoProfile $profile): array
    {
        $this->random = new Randomizer(new Mt19937($profile->seed));
        $this->names = Names::for($profile->region);
        $this->phones = 0;
        $this->phonePrefix = $profile->phone;
        $this->genders = [];
        $this->people = 0;
        $this->openFamilies = [];

        $this->settings->update(['school.levels' => $profile->levels]);

        $previous = $this->year($profile->previous, false, $profile);
        $current = $this->year($profile->current, true, $profile);
        [$classes, $ladder] = $this->classes($profile);

        $teachers = $this->teachers($owner, $classes, $profile);

        $own = Membership::query()->where('user_id', $owner->id)->firstOrFail();

        foreach ([[$own, 'Director', 'Leadership'], ...$profile->otherStaff] as [$membership, $job, $department]) {
            $this->fillStaffRecord($membership, $job, $department);
        }

        $lessons = $this->timetable($owner, $current, $classes, $teachers, $profile);

        $students = $this->activity->quietly(fn (): int => $this->students($classes, $ladder, $previous, $current, $profile));

        $attendance = $this->activity->quietly(fn (): array => $this->attendance->fill($profile, $previous, $current));
        $exams = $this->activity->quietly(fn (): array => $this->exams->fill($owner, $previous, $current, $profile->seed));
        $papers = $this->activity->quietly(fn (): int => $this->papers->fill($owner));

        // Fees and the expense log (Phase 5): the accountant takes the money; without one, the owner does.
        $school = School::query()->findOrFail($this->context->idOrFail());
        $cashiers = array_values(array_map(fn (array $s): Membership => $s[0], array_filter($profile->otherStaff, fn (array $s): bool => $s[1] === 'Accountant')));
        $fees = $this->activity->quietly(fn (): array => $this->fees->fill($school, $current, $cashiers === [] ? [$own] : $cashiers, $own, $profile->seed));
        $this->activity->quietly(fn (): int => $this->finance->fill($school, $owner, $cashiers[0] ?? $own, $students, $profile->seed));

        // Phase 6 (notices, homework, quiz, behaviour, survey, messages) for the school with the demo parent.
        $communication = $profile->parentUser === null ? null
            : $this->activity->quietly(fn (): array => $this->communication->fill($school, $owner, $profile->parentUser));
        // Phase 7 (leave, payroll, lesson plans, class diary) for the same school.
        $staffTools = $profile->parentUser === null ? null : $this->activity->quietly(fn (): array => $this->staffTools->fill($school, $owner,
            Student::query()->whereHas('user', fn ($q) => $q->where('username', DemoCommunication::STUDENT_USERNAME))->sole(), $profile->seed));

        // Last year is read-only now, as a school would have it.
        $previous->update(['archived_at' => Carbon::parse($profile->previous[2])->addDays(14)]);

        return ['students' => $students, 'teachers' => count($teachers), 'lessons' => $lessons, 'attendance' => $attendance, 'exams' => $exams, 'papers' => $papers,
            'fees' => $fees, 'communication' => $communication, 'staff_tools' => $staffTools];
    }

    /**
     * @param  array{0: string, 1: string, 2: string}  $dates  name, first day, last day
     */
    private function year(array $dates, bool $current, DemoProfile $profile): AcademicYear
    {
        [$name, $from, $to] = $dates;
        $year = AcademicYear::query()->create(['name' => $name, 'starts_on' => $from, 'ends_on' => $to, 'is_current' => $current]);

        foreach (self::splitTerms($from, $to, $profile->terms) as $n => [$start, $end]) {
            Term::query()->create(['academic_year_id' => $year->id, 'name' => $profile->termWord.' '.($n + 1), 'starts_on' => $start, 'ends_on' => $end]);
        }

        return $year;
    }

    /**
     * Splits a year into n terms of about equal length with no gap (same rule as the setup page).
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function splitTerms(string $from, string $to, int $n): array
    {
        $start = Carbon::parse($from);
        $total = (int) $start->diffInDays(Carbon::parse($to)) + 1;
        $out = [];

        for ($i = 0; $i < $n; $i++) {
            $first = $start->copy()->addDays((int) round($total * $i / $n));
            $last = $i === $n - 1 ? Carbon::parse($to) : $start->copy()->addDays((int) round($total * ($i + 1) / $n) - 1);
            $out[] = [$first->toDateString(), $last->toDateString()];
        }

        return $out;
    }

    /**
     * Classes, sections and subjects from the sample catalogue, plus the "moved up from" ladder.
     *
     * @return array{0: list<array{class: SchoolClass, level: string, position: int, sections: list<Section>}>, 1: array<int, SchoolClass>}
     */
    private function classes(DemoProfile $profile): array
    {
        $catalog = SampleData::levels();
        $subjects = [];
        $classes = [];
        $ladder = [];
        $sort = 0;
        $before = null;

        foreach ($profile->levels as $level) {
            $plan = $catalog[$level] ?? throw new RuntimeException("Unknown level [$level].");

            foreach ($plan['subjects'] as [$name, $code]) {
                $subjects[$code] ??= Subject::query()->firstOrCreate(['code' => $code], ['name' => $name]);
            }

            // KG leads into primary and primary into secondary; centres' levels stand alone.
            $before = in_array($level, ['primary', 'secondary'], true) ? $before : null;

            foreach ($plan['classes'] as $position => $name) {
                $class = SchoolClass::query()->create(['name' => $name, 'level' => $level, 'sort' => $sort += 10]);
                $sections = [];

                foreach ($profile->sections[$level] as $letter) {
                    $sections[] = Section::query()->create([
                        'class_id' => $class->id,
                        'name' => $letter,
                        'capacity' => 45,
                        'branch_id' => ($profile->branchOf[$level.':'.$letter] ?? null)?->id,
                    ])->setRelation('schoolClass', $class);
                }

                foreach ($plan['subjects'] as [, $code, $perWeek, $elective]) {
                    ClassSubject::query()->create(['class_id' => $class->id, 'subject_id' => $subjects[$code]->id, 'is_elective' => $elective, 'periods_per_week' => $perWeek]);
                }

                if ($before !== null) {
                    $ladder[$class->id] = $before;
                }

                $before = $class;
                $classes[] = ['class' => $class, 'level' => $level, 'position' => $position, 'sections' => $sections];
            }
        }

        return [$classes, $ladder];
    }

    /**
     * Shares out every lesson to teachers (about 24 a week each) and records who teaches what.
     *
     * @param  list<array{class: SchoolClass, level: string, position: int, sections: list<Section>}>  $classes
     * @return list<Membership>
     */
    private function teachers(User $owner, array $classes, DemoProfile $profile): array
    {
        $role = $this->roles->roleByKey(DefaultRoles::TEACHER) ?? throw new RuntimeException('Missing teacher role.');
        $pool = [];

        foreach ($profile->presetTeachers as $preset) {
            $pool[] = new TeacherLoad($preset['membership'], $preset['group'], $preset['branch']?->id);
        }

        $made = 0;

        foreach ($classes as $row) {
            $plan = ClassSubject::query()->with('subject')->where('class_id', $row['class']->id)->get();

            foreach ($row['sections'] as $section) {
                foreach ($plan as $cs) {
                    $subject = $cs->subject ?? throw new RuntimeException('Missing subject.');
                    $group = $row['level'].':'.$subject->code;
                    $teacher = null;

                    foreach ($pool as $candidate) {
                        if ($candidate->group === $group && $candidate->lessons + $cs->periods_per_week <= self::TEACHER_LOAD
                            && ($candidate->branchId === null || $candidate->branchId === $section->branch_id)) {
                            $teacher = $candidate;
                            break;
                        }
                    }

                    if ($teacher === null) {
                        $made++;
                        $teacher = new TeacherLoad($this->newTeacher($owner, $role, $profile->teacherPrefix.'.t'.str_pad((string) $made, 2, '0', STR_PAD_LEFT)), $group, null);
                        $pool[] = $teacher;
                    }

                    $teacher->lessons += $cs->periods_per_week;
                    $teacher->subject = $subject->name;
                    TeacherAssignment::query()->create(['membership_id' => $teacher->membership->id, 'section_id' => $section->id, 'subject_id' => $subject->id]);
                }
            }
        }

        foreach ($pool as $teacher) {
            $this->fillStaffRecord($teacher->membership, $teacher->subject.' teacher', $this->department($teacher->group));
        }

        return array_map(fn (TeacherLoad $t): Membership => $t->membership, $pool);
    }

    private function newTeacher(User $owner, Role $role, string $username): Membership
    {
        $gender = $this->random->getInt(0, 1) === 0 ? 'female' : 'male';
        $user = self::person($this->pick($this->names[$gender]).' '.$this->pick($this->names['family']), $username);
        $membership = Membership::query()->create(['user_id' => $user->id, 'status' => Membership::STATUS_ACTIVE]);
        $this->roles->setRoles($membership, [['role' => $role, 'branch' => null]], $owner);
        $this->genders[$membership->id] = $gender;

        return $membership;
    }

    /** Work and personal details, qualifications and (mostly) bank details for a staff record. */
    private function fillStaffRecord(Membership $membership, string $job, string $department): void
    {
        $profile = StaffProfile::query()->where('membership_id', $membership->id)->first();

        if ($profile === null) {
            return;
        }

        $gender = $this->genders[$membership->id] ?? ($this->random->getInt(0, 1) === 0 ? 'female' : 'male');
        $startYear = $this->random->getInt(2010, 2026);
        $name = (string) User::query()->whereKey($membership->user_id)->value('name');

        $this->activity->quietly(function () use ($profile, $job, $department, $gender, $startYear, $name): void {
            $profile->update([
                'job_title' => $job,
                'department' => $department,
                'employment_type' => $this->random->getInt(1, 10) <= 8 ? 'full_time' : 'part_time',
                'started_on' => sprintf('%d-%02d-01', $startYear, $startYear === 2026 ? 9 : $this->random->getInt(1, 9)),
                'gender' => $gender,
                'date_of_birth' => sprintf('%d-%02d-%02d', $this->random->getInt(1970, 1999), $this->random->getInt(1, 12), $this->random->getInt(1, 28)),
                'national_id' => (string) $this->random->getInt(10_000_000, 99_999_999),
                'address' => $this->pick(['Riverside Road', 'Hill View Estate', 'Market Street', 'Garden Lane', 'Station Road']).' '.$this->random->getInt(1, 120),
                'emergency_name' => $this->pick($this->names['female']).' '.$this->pick($this->names['family']),
                'emergency_phone' => $this->phone(),
                'emergency_relation' => $this->pick(['Spouse', 'Sister', 'Brother', 'Parent']),
                'qualifications' => [
                    ['title' => $this->pick(['BEd', 'BA', 'BSc', 'Diploma in Education']).' '.$department, 'institution' => $this->pick(['National University', 'Teachers College', 'City University']), 'year' => max(1990, $startYear - $this->random->getInt(0, 4))],
                ],
            ]);

            if ($this->random->getInt(1, 10) <= 7) {
                StaffBankDetail::query()->create([
                    'staff_profile_id' => $profile->id,
                    'bank_name' => $this->pick(['First Community Bank', 'Unity Bank', 'Savings Cooperative']),
                    'branch_name' => 'Town branch',
                    'account_name' => $name,
                    'account_number' => (string) $this->random->getInt(1_000_000_000, 9_999_999_999),
                    'mobile_money' => $this->phone(),
                ]);
            }
        });
    }

    private function department(string $group): string
    {
        [$level, $code] = explode(':', $group) + [1 => ''];

        return match (true) {
            $level === 'kg' => 'Early years',
            in_array($code, ['MATH', 'NUM', 'SCI', 'PHY', 'CHE', 'BIO', 'ICT', 'CB', 'OFF', 'PRG'], true) => 'Maths and science',
            in_array($code, ['ENG', 'FR', 'AR', 'LIT', 'SPK', 'RW', 'GRM'], true) => 'Languages',
            in_array($code, ['SST', 'HIS', 'GEO'], true) => 'Humanities',
            default => 'Arts, sports and skills',
        };
    }

    /**
     * Bell times, a generated timetable for every section, class teachers and a few cover lessons.
     *
     * @param  list<array{class: SchoolClass, level: string, position: int, sections: list<Section>}>  $classes
     * @param  list<Membership>  $teachers
     */
    private function timetable(User $owner, AcademicYear $year, array $classes, array $teachers, DemoProfile $profile): int
    {
        $schedule = BellSchedule::query()->create(['name' => 'School day', 'weekdays' => $profile->weekdays]);
        $time = Carbon::parse('2000-01-01 '.$profile->dayStarts);
        $breakAfter = [intdiv($profile->periods, 2) => ['Break', 20]];

        if ($profile->periods >= 7) {
            $breakAfter = [3 => ['Break', 20], 6 => ['Lunch', 40]];
        }

        for ($p = 1; $p <= $profile->periods; $p++) {
            $end = $time->copy()->addMinutes($profile->lessonMinutes);
            Period::query()->create(['bell_schedule_id' => $schedule->id, 'name' => 'Lesson '.$p, 'starts_at' => $time->format('H:i'), 'ends_at' => $end->format('H:i'), 'is_break' => false]);
            $time = $end;

            if (isset($breakAfter[$p]) && $p < $profile->periods) {
                [$label, $minutes] = $breakAfter[$p];
                $end = $time->copy()->addMinutes($minutes);
                Period::query()->create(['bell_schedule_id' => $schedule->id, 'name' => $label, 'starts_at' => $time->format('H:i'), 'ends_at' => $end->format('H:i'), 'is_break' => true]);
                $time = $end;
            }
        }

        $sections = [];

        foreach ($classes as $row) {
            array_push($sections, ...$row['sections']);
        }

        $result = $this->generator->build($year, $sections, false, $profile->seed);

        $this->activity->quietly(function () use ($result, $year): void {
            foreach ($result['entries'] as $entry) {
                TimetableEntry::query()->create(['academic_year_id' => $year->id] + $entry);
            }
        });

        // Class teacher: the teacher with the most lessons in the section, one section each.
        $taken = [];

        foreach ($sections as $section) {
            $counts = TimetableEntry::query()->where('section_id', $section->id)->whereNotNull('teacher_id')
                ->selectRaw('teacher_id, count(*) as lessons')->groupBy('teacher_id')->orderByDesc('lessons')->orderBy('teacher_id')
                ->pluck('lessons', 'teacher_id')->all();

            foreach (array_keys($counts) as $teacherId) {
                if (! isset($taken[$teacherId])) {
                    $taken[$teacherId] = true;
                    $section->update(['class_teacher_id' => $teacherId]);
                    break;
                }
            }
        }

        $this->coverLessons($owner, $year, $teachers, $profile);

        return $result['placed'];
    }

    /**
     * A few cover lessons on the next school days, so the substitutions page has something.
     *
     * @param  list<Membership>  $teachers
     */
    private function coverLessons(User $owner, AcademicYear $year, array $teachers, DemoProfile $profile): void
    {
        $day = Carbon::parse($profile->current[1])->max(Carbon::today());
        $made = 0;

        for ($i = 0; $i < 14 && $made < 3; $i++, $day = $day->copy()->addDay()) {
            if (! in_array($day->dayOfWeek, $profile->weekdays, true)) {
                continue;
            }

            $entry = TimetableEntry::query()->where('academic_year_id', $year->id)->where('weekday', $day->dayOfWeek)
                ->whereNotNull('teacher_id')->orderBy('id')->skip($made * 7)->first();

            if ($entry === null) {
                continue;
            }

            // Someone free at that time.
            $busy = TimetableEntry::query()->where('academic_year_id', $year->id)->where('weekday', $entry->weekday)
                ->where('period_id', $entry->period_id)->whereNotNull('teacher_id')->pluck('teacher_id')->all();
            $free = array_values(array_filter($teachers, fn (Membership $m): bool => ! in_array($m->id, $busy, true)));

            Substitution::query()->create([
                'timetable_entry_id' => $entry->id,
                'on_date' => $day->toDateString(),
                'substitute_id' => $free[0]->id ?? null,
                'note' => $this->pick(['Teacher at a workshop', 'Teacher is ill', 'School trip']),
                'created_by' => $owner->id,
            ]);
            $made++;
        }
    }

    /**
     * @param  list<array{class: SchoolClass, level: string, position: int, sections: list<Section>}>  $classes
     * @param  array<int, SchoolClass>  $ladder
     */
    private function students(array $classes, array $ladder, AcademicYear $previous, AcademicYear $current, DemoProfile $profile): int
    {
        $made = 0;
        $parentLinked = $profile->parentUser === null;
        $parentFamily = null;
        $sectionsByClass = [];

        foreach ($classes as $row) {
            $sectionsByClass[$row['class']->id] = $row['sections'];
        }

        foreach ($classes as $index => $row) {
            $level = $row['level'];
            $adult = in_array($level, self::ADULT_LEVELS, true);
            $below = $ladder[$row['class']->id] ?? null;
            $electives = ClassSubject::query()->where('class_id', $row['class']->id)->where('is_elective', true)->pluck('subject_id')->all();

            foreach ($row['sections'] as $section) {
                for ($n = 0; $n < $profile->perSection[$level]; $n++) {
                    // The demo parent account has two children: the very first student, and one in primary school
                    // (Grade 4 or up; positions count from 0) who signs in and has exam results — or, with no primary classes, two classes up.
                    $family = null;

                    if (! $parentLinked) {
                        if ($parentFamily === null) {
                            $family = $parentFamily = $this->newFamily($profile, $profile->parentUser);
                        } elseif (in_array('primary', $profile->levels, true) ? $level === 'primary' && $row['position'] >= 3 : $index >= 2) {
                            $family = $parentFamily;
                            $parentLinked = true;
                        }
                    }

                    $student = $this->student($row, $section, $below, $sectionsByClass, $previous, $current, $adult, $family, $profile);

                    if ($electives !== []) {
                        StudentSubject::query()->create(['student_id' => $student->id, 'subject_id' => $this->pick($electives), 'academic_year_id' => $current->id]);
                    }

                    $made++;
                }
            }
        }

        $made += $this->formerStudents($classes, $previous, $current, $profile);

        return $made;
    }

    /**
     * @param  array{class: SchoolClass, level: string, position: int, sections: list<Section>}  $row
     * @param  array<int, list<Section>>  $sectionsByClass
     */
    private function student(array $row, Section $section, ?SchoolClass $below, array $sectionsByClass, AcademicYear $previous, AcademicYear $current, bool $adult, ?DemoFamily $family, DemoProfile $profile): Student
    {
        // Years at this school: 0 = new this year. Only classes with a class below can have older students.
        $years = $below === null ? 0 : $this->random->getInt(0, min(6, $row['position'] + ($row['level'] === 'secondary' ? 6 : 1)));
        $admitted = $years === 0
            ? ($this->random->getInt(1, 10) === 1 ? $this->dateBetween($current->starts_on->toDateString(), Carbon::today()->min($current->ends_on)->toDateString()) : $current->starts_on->toDateString())
            : $previous->starts_on->copy()->subYears($years - 1)->toDateString();

        $student = $this->newStudent($row, $section, $admitted, $adult, $family, $profile);

        if ($below !== null && $years > 0) {
            $sections = $sectionsByClass[$below->id];
            $before = collect($sections)->firstWhere('name', $section->name) ?? $sections[0];
            $this->enrollments->enroll($student, $before, $previous, max($admitted, $previous->starts_on->toDateString()));
            $this->enrollments->endAll($student, $previous->ends_on->toDateString());
        }

        $this->enrollments->enroll($student, $section, $current, max($admitted, $current->starts_on->toDateString()));

        return $student;
    }

    /**
     * Students who finished last year (top class) and a few who left this year.
     *
     * @param  list<array{class: SchoolClass, level: string, position: int, sections: list<Section>}>  $classes
     */
    private function formerStudents(array $classes, AcademicYear $previous, AcademicYear $current, DemoProfile $profile): int
    {
        $made = 0;
        $top = end($classes);

        if ($top === false) {
            return 0;
        }

        for ($i = 0; $i < $profile->alumni; $i++) {
            $section = $top['sections'][$i % count($top['sections'])];
            $student = $this->newStudent($top, $section, $previous->starts_on->copy()->subYears(2)->toDateString(), in_array($top['level'], self::ADULT_LEVELS, true), null, $profile, $previous->starts_on);
            $this->enrollments->enroll($student, $section, $previous, $previous->starts_on->toDateString());
            $this->enrollments->endAll($student, $previous->ends_on->toDateString());
            $student->update(['status' => 'alumni', 'left_on' => $previous->ends_on->toDateString(), 'left_reason' => 'Finished school']);
            $made++;
        }

        for ($i = 0; $i < $profile->left; $i++) {
            $row = $classes[$i % count($classes)];
            $section = $row['sections'][0];
            $leftOn = $this->dateBetween($current->starts_on->copy()->addDays(20)->toDateString(), Carbon::today()->min($current->ends_on)->toDateString());
            $student = $this->newStudent($row, $section, $current->starts_on->toDateString(), in_array($row['level'], self::ADULT_LEVELS, true), null, $profile);
            $this->enrollments->enroll($student, $section, $current, $current->starts_on->toDateString());
            $this->enrollments->endAll($student, $leftOn);
            $student->update(['status' => 'left', 'left_on' => $leftOn, 'left_reason' => $this->pick(['Moved to another town', 'Changed school', 'Family moved abroad'])]);
            $made++;
        }

        return $made;
    }

    /**
     * @param  array{class: SchoolClass, level: string, position: int, sections: list<Section>}  $row
     */
    private function newStudent(array $row, Section $section, string $admitted, bool $adult, ?DemoFamily $family, DemoProfile $profile, ?Carbon $ageAt = null): Student
    {
        $gender = $this->random->getInt(0, 1) === 0 ? 'female' : 'male';
        $age = $adult ? $this->random->getInt(17, 34) : $this->age($row['level'], $row['position']);
        $ageAt ??= Carbon::parse($profile->current[1]);
        $born = $ageAt->copy()->subYears($age)->subDays($this->random->getInt(0, 364))->toDateString();

        if (! $adult) {
            $family ??= $this->familyFor($profile);
        }

        $student = $this->creator->create([
            'first_name' => $this->pick($this->names[$gender]),
            'last_name' => $family->surname ?? $this->pick($this->names['family']),
            'gender' => $gender,
            'date_of_birth' => $born,
            'admitted_on' => $admitted,
            'family_id' => $family?->family->id,
            'phone' => $adult ? $this->phone() : null,
            'email' => $adult ? 'student'.(++$this->people).'@example.com' : null,
            'address' => $this->pick(['Riverside Road', 'Hill View Estate', 'Market Street', 'Garden Lane', 'Station Road']).' '.$this->random->getInt(1, 120),
        ], null);

        if ($family !== null) {
            foreach ($family->guardians as $i => [$guardian, $relation]) {
                StudentGuardian::query()->create(['student_id' => $student->id, 'guardian_id' => $guardian->id, 'relation' => $relation, 'is_primary' => $i === 0, 'is_emergency' => true, 'can_pick_up' => true]);
            }
        } else {
            $contact = $this->guardian($this->pick($this->names['female']), $this->pick($this->names['family']), null);
            StudentGuardian::query()->create(['student_id' => $student->id, 'guardian_id' => $contact->id, 'relation' => $this->pick(['other', 'sibling']), 'is_primary' => true, 'is_emergency' => true, 'can_pick_up' => false]);
        }

        if ($this->random->getInt(1, 100) <= 12) {
            $this->medical($student);
        }

        return $student;
    }

    private function age(string $level, int $position): int
    {
        return match ($level) {
            'kg' => 4 + $position,
            'primary' => 6 + $position,
            'secondary' => 12 + $position,
            default => $this->random->getInt(10, 15),
        };
    }

    /**
     * An existing family with room (siblings) about one time in four, otherwise a new one.
     */
    private function familyFor(DemoProfile $profile): DemoFamily
    {
        if ($this->openFamilies !== [] && $this->random->getInt(1, 4) === 1) {
            $key = $this->random->getInt(0, count($this->openFamilies) - 1);
            $family = $this->openFamilies[$key];

            if (++$family->children >= 3) {
                array_splice($this->openFamilies, $key, 1);
            }

            return $family;
        }

        return $this->newFamily($profile, null);
    }

    private function newFamily(DemoProfile $profile, ?User $parent): DemoFamily
    {
        $patronymic = in_array($profile->region, ['ethiopia', 'somalia'], true);
        $surname = $parent === null ? $this->pick($this->names['family']) : (string) str($parent->name)->afterLast(' ');
        $guardians = [];

        if ($parent !== null) {
            $guardians[] = [$this->guardian((string) str($parent->name)->before(' '), $surname, $parent), 'mother'];
        } else {
            $both = $this->random->getInt(1, 10) <= 7;
            $mother = $this->guardian($this->pick($this->names['female']), $patronymic ? $this->pick($this->names['family']) : $surname, null);

            // Where children take their father's first name, the family name IS the father's first name.
            $father = fn (): Guardian => $this->guardian($patronymic ? $surname : $this->pick($this->names['male']), $patronymic ? $this->pick($this->names['family']) : $surname, null);

            $guardians = match (true) {
                $both => [[$mother, 'mother'], [$father(), 'father']],
                $this->random->getInt(1, 3) === 1 => [[$this->guardian($this->pick($this->names['female']), $this->pick($this->names['family']), null), $this->pick(['grandparent', 'guardian'])]],
                default => [[$mother, 'mother']],
            };
        }

        $family = new DemoFamily(Family::query()->create(['name' => $surname.' family']), $surname, $guardians);

        if ($parent === null) {
            $this->openFamilies[] = $family;
        }

        return $family;
    }

    private function guardian(string $first, string $last, ?User $user): Guardian
    {
        return Guardian::query()->create([
            'first_name' => $first,
            'last_name' => $last,
            'phone' => $this->phone(),
            'email' => $user !== null ? $user->email : ($this->random->getInt(1, 2) === 1 ? 'parent'.(++$this->people).'@example.com' : null),
            'occupation' => $this->pick(['Teacher', 'Nurse', 'Trader', 'Farmer', 'Driver', 'Engineer', 'Accountant', 'Shop owner', 'Tailor', 'Mechanic']),
            'user_id' => $user?->id,
        ]);
    }

    private function medical(Student $student): void
    {
        $allergy = $this->random->getInt(1, 10) <= 4 ? $this->pick(['Peanuts', 'Penicillin', 'Bee stings', 'Eggs', 'Dust']) : null;
        $condition = $this->random->getInt(1, 10) <= 3 ? $this->pick(['Asthma', 'Epilepsy', 'Type 1 diabetes', 'Sickle cell']) : null;

        StudentMedical::query()->create([
            'student_id' => $student->id,
            'blood_group' => $this->pick(self::BLOOD_GROUPS),
            'allergies' => $allergy,
            'conditions' => $condition,
            'medications' => $condition === 'Asthma' ? 'Inhaler, kept in the school office' : null,
            'notes' => $this->random->getInt(1, 2) === 1 ? 'Wears glasses.' : null,
            'has_alert' => $allergy !== null || $condition !== null,
        ]);
    }

    /** Made-up phone numbers that never repeat within a school. */
    private function phone(): string
    {
        $this->phones++;

        return $this->phonePrefix.str_pad((string) (10_000_000 + ($this->phones * 7_919) % 89_999_999), 8, '0', STR_PAD_LEFT);
    }

    private function dateBetween(string $from, string $to): string
    {
        $start = Carbon::parse($from);
        $days = max(0, (int) $start->diffInDays(Carbon::parse($to)));

        return $start->addDays($this->random->getInt(0, $days))->toDateString();
    }

    /**
     * @template T
     *
     * @param  array<int|string, T>  $items
     * @return T
     */
    private function pick(array $items): mixed
    {
        $values = array_values($items);

        return $values[$this->random->getInt(0, count($values) - 1)];
    }

    /** A demo sign-in; every demo account uses the demo password. */
    public static function person(string $name, string $username, string $password = 'demo-password'): User
    {
        $user = User::query()->create([
            'name' => $name,
            'email' => "$username@schoolms.test",
            'username' => $username,
            'password' => $password,
            'locale' => 'en',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }
}
