<?php

declare(strict_types=1);

namespace Modules\Students\Imports;

use App\Access\FieldAccess;
use App\Activity\ActivityLog;
use App\Imports\ImportColumn;
use App\Imports\Importer;
use App\Imports\ImportValues;
use App\Imports\RowCheck;
use App\Models\User;
use Modules\Students\FieldGuard;
use Modules\Students\Models\Student;
use Modules\Students\Models\StudentGuardian;
use Modules\Students\StudentScope;

/** Parents for students who are already in the school, found by student number (D66). */
final class GuardianImporter implements Importer
{
    use ImportsGuardians;

    public function __construct(
        private readonly FieldGuard $fields,
        private readonly StudentScope $scope,
        private readonly ActivityLog $activity,
    ) {}

    public function key(): string
    {
        return 'guardians';
    }

    public function label(): string
    {
        return 'imports.types.guardians';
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
        $columns = $this->guardianColumns('guardian', $contact);

        return [
            new ImportColumn('student_no', 'imports.columns.student_no', true, 'DEMO-2026-0001', 'imports.help.existing_student'),
            new ImportColumn('guardian_name', 'imports.columns.guardian_name', true, 'Fatuma Ali', 'imports.help.guardian_name'),
            ...array_slice($columns, 1),
        ];
    }

    public function check(array $rows, User $user): array
    {
        $seen = [];
        $checks = [];

        foreach ($rows as $row) {
            $check = new RowCheck;
            $student = $this->student($row['student_no'] ?? null, $user);

            if (($row['student_no'] ?? null) === null) {
                $check->error('student_no', __('Required.'));
            } elseif ($student === null) {
                $check->error('student_no', __('No student with this number.'));
            }

            $phones = $this->checkGuardian($row, 'guardian', $check, true);

            if ($check->ok() && $student !== null) {
                $name = mb_strtolower((string) $row['guardian_name']);
                $key = $student->id.'|'.$name.'|'.implode(',', $phones);

                $linked = StudentGuardian::query()->where('student_id', $student->id)->with('guardian')->get()
                    ->first(fn (StudentGuardian $l): bool => $l->guardian !== null
                        && (mb_strtolower($l->guardian->fullName()) === $name || ($phones !== [] && $l->guardian->phone === $phones[0])));

                if ($linked !== null) {
                    $check->duplicate = __(':name is already a parent of this student.', ['name' => (string) $linked->guardian?->fullName()]);
                } elseif (isset($seen[$key])) {
                    $check->duplicate = __('The same parent is in the file twice.');
                }

                $seen[$key] = true;
                $check->notes[] = __('For :name.', ['name' => $student->fullName()]);
            }

            $checks[] = $check;
        }

        return $checks;
    }

    public function checkRun(array $rows, User $user): ?string
    {
        return null;
    }

    public function save(array $row, User $user): array
    {
        $student = $this->student($row['student_no'] ?? null, $user) ?? abort(422, __('No student with this number.'));
        $this->attachGuardian($student, $row, 'guardian', true);

        return ['label' => ImportValues::splitName((string) $row['guardian_name'])[0].' → '.$student->fullName()];
    }

    /** Only students the person may see (teachers: their own classes). */
    private function student(?string $number, User $user): ?Student
    {
        return $number === null ? null : $this->scope->apply(Student::query(), $user)->where('student_no', $number)->first();
    }
}
