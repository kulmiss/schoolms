<?php

declare(strict_types=1);

namespace Modules\Students\Imports;

use App\Access\FieldAccess;
use App\Activity\ActivityLog;
use App\Imports\ImportColumn;
use App\Imports\Importer;
use App\Imports\ImportValues;
use App\Imports\RowCheck;
use App\Models\School;
use App\Models\User;
use App\Schools\PlanLimits;
use App\Tenancy\CurrentSchool;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Section;
use Modules\Students\Enrollments;
use Modules\Students\FieldGuard;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Modules\Students\StudentCreator;
use Modules\Students\StudentNumbers;

/**
 * Students with up to two parents per row (D66). A row is a duplicate when a student with the
 * same name and birth date exists and one of the row's parent phones belongs to that student's
 * parents (or the row gives no parent phone, so it cannot be told apart).
 */
final class StudentImporter implements Importer
{
    use ImportsGuardians;

    public function __construct(
        private readonly FieldGuard $fields,
        private readonly StudentNumbers $numbers,
        private readonly StudentCreator $creator,
        private readonly CurrentSchool $context,
        private readonly PlanLimits $limits,
        private readonly ActivityLog $activity,
    ) {}

    /** @var array<string, array{class: SchoolClass, sections: array<string, Section>}>|null */
    private ?array $sectionsMemo = null;

    private AcademicYear|false|null $yearMemo = false;

    public function key(): string
    {
        return 'students';
    }

    public function label(): string
    {
        return 'imports.types.students';
    }

    public function permission(): string
    {
        return 'students.manage';
    }

    public function module(): string
    {
        return 'students';
    }

    public function columns(User $user): array
    {
        $contact = $this->fields->level($user, 'students.contact') === FieldAccess::Edit;
        $identity = $this->fields->level($user, 'students.identity') === FieldAccess::Edit;
        $columns = [];

        if ($this->numbers->isManual()) {
            $columns[] = new ImportColumn('student_no', 'imports.columns.student_no', true, 'ADM/2026/001', 'imports.help.student_no');
        }

        array_push($columns,
            new ImportColumn('first_name', 'imports.columns.first_name', true, 'Amina'),
            new ImportColumn('middle_name', 'imports.columns.middle_name', false, ''),
            new ImportColumn('last_name', 'imports.columns.last_name', true, 'Yusuf'),
            new ImportColumn('gender', 'imports.columns.gender', false, 'F', 'imports.help.gender'),
            new ImportColumn('date_of_birth', 'imports.columns.date_of_birth', false, '2019-03-10', 'imports.help.date'),
            new ImportColumn('admitted_on', 'imports.columns.admitted_on', false, '2026-09-01', 'imports.help.admitted_on'),
            new ImportColumn('class', 'imports.columns.class', false, 'Grade 1', 'imports.help.class'),
            new ImportColumn('section', 'imports.columns.section', false, 'A', 'imports.help.section'),
        );

        if ($contact) {
            array_push($columns,
                new ImportColumn('phone', 'imports.columns.phone', false, '+251 911 000 000', 'imports.help.phone'),
                new ImportColumn('email', 'imports.columns.email', false, ''),
                new ImportColumn('address', 'imports.columns.address', false, 'Bole, Addis Ababa'),
            );
        }

        if ($identity) {
            $columns[] = new ImportColumn('national_id', 'imports.columns.national_id', false, '');
        }

        return [...$columns, ...$this->guardianColumns('guardian', $contact), ...$this->guardianColumns('guardian2', $contact)];
    }

    public function check(array $rows, User $user): array
    {
        $school = $this->context->get() ?? abort(403);
        $today = now($school->timezone)->toDateString();
        $year = $this->year();
        $sections = $this->sections();
        $this->loadGuardians($this->phonesIn($rows));
        $twins = $this->twins($rows, $school);
        $taken = $year === null ? [] : Enrollment::query()->where('academic_year_id', $year->id)->whereNull('ends_on')
            ->selectRaw('section_id, count(*) as n')->groupBy('section_id')->pluck('n', 'section_id')->map(fn ($n): int => (int) $n)->all();
        $seenNumbers = [];
        $seenKeys = [];
        $checks = [];

        foreach ($rows as $row) {
            $check = new RowCheck;

            foreach (['first_name', 'last_name'] as $key) {
                if (($row[$key] ?? null) === null) {
                    $check->error($key, __('Required.'));
                } elseif (mb_strlen((string) $row[$key]) > 60) {
                    $check->error($key, __('At most :max letters.', ['max' => '60']));
                }
            }

            if (mb_strlen((string) ($row['middle_name'] ?? '')) > 60) {
                $check->error('middle_name', __('At most :max letters.', ['max' => '60']));
            }

            if (ImportValues::gender($row['gender'] ?? null) === false) {
                $check->error('gender', __('Write F or M.'));
            }

            $dob = ImportValues::date($row['date_of_birth'] ?? null, $school);

            if ($dob === false) {
                $check->error('date_of_birth', __('Not a date.'));
            } elseif ($dob !== null && ($dob >= $today || $dob < '1900-01-01')) {
                $check->error('date_of_birth', __('The birth date must be in the past.'));
            }

            $admitted = ImportValues::date($row['admitted_on'] ?? null, $school);

            if ($admitted === false) {
                $check->error('admitted_on', __('Not a date.'));
            }

            if ($this->numbers->isManual()) {
                $this->checkNumber($row, $check, $seenNumbers);
            }

            $section = $this->checkPlace($row, $check, $sections, $year !== null);

            if ($section !== null && $check->ok()) {
                // Room in the section, counting earlier rows of the file.
                $taken[$section->id] = ($taken[$section->id] ?? 0) + 1;

                if ($section->capacity !== null && $taken[$section->id] > $section->capacity) {
                    $check->error('section', __('This section is full (:max students).', ['max' => (string) $section->capacity]));
                }
            }

            if (array_key_exists('email', $row) && $row['email'] !== null && filter_var($row['email'], FILTER_VALIDATE_EMAIL) === false) {
                $check->error('email', __('Not an email address.'));
            }

            if (array_key_exists('phone', $row) && ImportValues::phone($row['phone']) === false) {
                $check->error('phone', __('Not a phone number.'));
            }

            foreach (['address' => 500, 'national_id' => 60] as $key => $max) {
                if (mb_strlen((string) ($row[$key] ?? '')) > $max) {
                    $check->error($key, __('At most :max letters.', ['max' => (string) $max]));
                }
            }

            $phones = [...$this->checkGuardian($row, 'guardian', $check), ...$this->checkGuardian($row, 'guardian2', $check)];

            if (count($phones) !== count(array_unique($phones))) {
                $check->error('guardian2_phone', __('Both parents have the same phone number.'));
            }

            if ($check->ok()) {
                $this->checkDuplicate($row, $dob ?: null, $phones, $check, $seenKeys, $twins);
            }

            $checks[] = $check;
        }

        return $checks;
    }

    public function checkRun(array $rows, User $user): ?string
    {
        $school = $this->context->get() ?? abort(403);
        $max = $this->limits->maxStudents($school);

        if ($max === null) {
            return null;
        }

        $room = $max - Student::query()->where('status', 'active')->count();

        return count($rows) > $room
            ? (string) __('Your plan allows :max active students. Only :room more fit; this import has :count.', ['max' => (string) $max, 'room' => (string) max(0, $room), 'count' => (string) count($rows)])
            : null;
    }

    public function save(array $row, User $user): array
    {
        $school = $this->context->get() ?? abort(403);
        $sections = $this->sections();

        $data = [
            'first_name' => (string) $row['first_name'],
            'middle_name' => $row['middle_name'] ?? null,
            'last_name' => (string) $row['last_name'],
            'gender' => ImportValues::gender($row['gender'] ?? null) ?: null,
            'date_of_birth' => ImportValues::date($row['date_of_birth'] ?? null, $school) ?: null,
            'admitted_on' => ImportValues::date($row['admitted_on'] ?? null, $school) ?: now($school->timezone)->toDateString(),
        ];

        if ($this->numbers->isManual()) {
            $data['student_no'] = (string) $row['student_no'];
        }

        // Only columns this person may fill exist in the row (see columns()).
        foreach (['phone', 'email', 'address', 'national_id'] as $key) {
            if (array_key_exists($key, $row)) {
                $data[$key] = $key === 'phone' ? (ImportValues::phone($row[$key]) ?: null) : $row[$key];
            }
        }

        // The plan limit was checked once for the whole import (checkRun, school locked).
        $student = $this->creator->create($data, $this->placeOf($row, $sections), checkLimit: false, year: $this->year());

        foreach (['guardian', 'guardian2'] as $i => $prefix) {
            $this->attachGuardian($student, $row, $prefix, $i === 0);
        }

        return ['label' => $student->fullName().' ('.$student->student_no.')'];
    }

    /**
     * @param  array<string, string|null>  $row
     * @param  array<string, true>  $seen
     */
    private function checkNumber(array $row, RowCheck $check, array &$seen): void
    {
        $number = $row['student_no'] ?? null;

        if ($number === null) {
            $check->error('student_no', __('Required.'));
        } elseif (preg_match('/^[A-Za-z0-9\-\/_.]{1,40}$/', $number) !== 1) {
            $check->error('student_no', __('Use letters, numbers, - / _ . only.'));
        } elseif (isset($seen[mb_strtolower($number)]) || Student::query()->withTrashed()->where('student_no', $number)->exists()) {
            $check->error('student_no', __('This number is already used.'));
        } else {
            $seen[mb_strtolower($number)] = true;
        }
    }

    /**
     * @param  array<string, string|null>  $row
     * @param  array<string, array{class: SchoolClass, sections: array<string, Section>}>  $sections
     */
    private function checkPlace(array $row, RowCheck $check, array $sections, bool $hasYear): ?Section
    {
        $class = $row['class'] ?? null;
        $section = $row['section'] ?? null;

        if ($class === null) {
            if ($section !== null) {
                $check->error('class', __('Write the class too.'));
            }

            return null;
        }

        if (! $hasYear) {
            $check->error('class', __('Add a school year first.'));

            return null;
        }

        $found = $sections[mb_strtolower($class)] ?? null;

        if ($found === null) {
            $check->error('class', __('No class with this name.'));

            return null;
        }

        if ($section === null) {
            if (count($found['sections']) === 1) {
                return array_values($found['sections'])[0];
            }

            $check->error('section', __('This class has more than one section. Write which one.'));

            return null;
        }

        $match = $found['sections'][mb_strtolower($section)] ?? null;

        if ($match === null) {
            $check->error('section', __('No section with this name in this class.'));
        }

        return $match;
    }

    /**
     * @param  array<string, string|null>  $row
     * @param  list<string>  $phones
     * @param  array<string, true>  $seen
     * @param  array<string, list<array{label: string, phones: list<string>}>>  $twins
     */
    private function checkDuplicate(array $row, ?string $dob, array $phones, RowCheck $check, array &$seen, array $twins): void
    {
        $name = mb_strtolower((string) $row['first_name']).'|'.mb_strtolower((string) $row['last_name']);
        sort($phones);
        $key = $name.'|'.$dob.'|'.implode(',', $phones);

        if (isset($seen[$key])) {
            $check->duplicate = __('The same student is in the file twice.');

            return;
        }

        $seen[$key] = true;

        foreach ($dob === null ? [] : ($twins[$name.'|'.$dob] ?? []) as $twin) {
            if ($phones === [] || array_intersect($phones, $twin['phones']) !== []) {
                $check->duplicate = __('Already in the school: :name.', ['name' => $twin['label']]);

                return;
            }
        }
    }

    /**
     * Students already in the school with a birth date found in the file, by "first|last|birth date",
     * with their parents' phones. One query for the whole file.
     *
     * @param  list<array<string, string|null>>  $rows
     * @return array<string, list<array{label: string, phones: list<string>}>>
     */
    private function twins(array $rows, School $school): array
    {
        $dates = [];

        foreach ($rows as $row) {
            $dob = ImportValues::date($row['date_of_birth'] ?? null, $school);

            if (is_string($dob)) {
                $dates[$dob] = true;
            }
        }

        $out = [];

        foreach (array_chunk(array_keys($dates), 500) as $chunk) {
            $found = Student::query()->whereIn('date_of_birth', $chunk)->with('guardianLinks.guardian')->get();

            foreach ($found as $student) {
                $key = mb_strtolower($student->first_name).'|'.mb_strtolower($student->last_name).'|'.$student->date_of_birth?->toDateString();
                $out[$key][] = [
                    'label' => $student->fullName().' ('.$student->student_no.')',
                    'phones' => array_values(array_filter($student->guardianLinks->map(fn (StudentGuardian $l): ?string => $l->guardian?->phone)->all())),
                ];
            }
        }

        return $out;
    }

    private function year(): ?AcademicYear
    {
        if ($this->yearMemo === false) {
            $this->yearMemo = Enrollments::currentYear();
        }

        return $this->yearMemo;
    }

    /**
     * Classes by lower-case name, each with its sections by lower-case name.
     *
     * @return array<string, array{class: SchoolClass, sections: array<string, Section>}>
     */
    private function sections(): array
    {
        if ($this->sectionsMemo !== null) {
            return $this->sectionsMemo;
        }

        $out = [];

        foreach (SchoolClass::query()->with('sections')->get() as $class) {
            $byName = [];

            foreach ($class->sections as $section) {
                $section->setRelation('schoolClass', $class);
                $byName[mb_strtolower($section->name)] = $section;
            }

            $out[mb_strtolower($class->name)] = ['class' => $class, 'sections' => $byName];
        }

        return $this->sectionsMemo = $out;
    }

    /**
     * @param  array<string, string|null>  $row
     * @param  array<string, array{class: SchoolClass, sections: array<string, Section>}>  $sections
     */
    private function placeOf(array $row, array $sections): ?Section
    {
        $class = $row['class'] ?? null;

        if ($class === null) {
            return null;
        }

        $found = $sections[mb_strtolower($class)];
        $section = $row['section'] ?? null;

        return $section === null ? array_values($found['sections'])[0] : $found['sections'][mb_strtolower($section)];
    }
}
