<?php

declare(strict_types=1);

namespace Modules\Fees\Imports;

use App\Access\Access;
use App\Imports\ImportColumn;
use App\Imports\Importer;
use App\Imports\ImportValues;
use App\Imports\RowCheck;
use App\Models\School;
use App\Models\User;
use App\Money\Money;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Modules\Academic\Models\AcademicYear;
use Modules\Fees\Charges;
use Modules\Fees\Credits;
use Modules\Fees\Models\CreditEntry;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Models\Student;
use Modules\Students\StudentScope;

/**
 * Old balances from the school's previous system (brief, D108). Owner only. Per student either
 * what is still owed (a charge of the fee type "OPEN" in the current year) or credit (into the
 * credit book, which then pays fees by itself). A student who already has an old balance is
 * shown as a duplicate, so the same file twice does not count it twice.
 */
final class OpeningBalanceImporter implements Importer
{
    public const TYPE_CODE = 'OPEN';

    public function __construct(
        private readonly Charges $charges,
        private readonly Credits $credits,
        private readonly StudentScope $scope,
        private readonly Access $access,
        private readonly CurrentSchool $context,
    ) {}

    public function key(): string
    {
        return 'opening_balances';
    }

    public function label(): string
    {
        return 'imports.types.opening_balances';
    }

    public function permission(): string
    {
        return 'fees.opening_balances';
    }

    public function module(): string
    {
        return 'fees';
    }

    public function columns(User $user): array
    {
        return [
            new ImportColumn('student_no', 'imports.columns.student_no', true, 'DEMO-2026-0001', 'imports.help.existing_student'),
            new ImportColumn('owed', 'imports.columns.owed', false, '2500.00', 'imports.help.owed'),
            new ImportColumn('credit', 'imports.columns.credit', false, '', 'imports.help.credit'),
            new ImportColumn('due_on', 'imports.columns.due_on', false, '', 'imports.help.due_on'),
        ];
    }

    public function check(array $rows, User $user): array
    {
        $school = $this->school();
        $year = $this->year();
        $today = Carbon::now($school->timezone)->toDateString();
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

            $owed = $this->amount($row['owed'] ?? null, $school->currency);
            $credit = $this->amount($row['credit'] ?? null, $school->currency);

            if ($owed === false) {
                $check->error('owed', __('Write an amount above 0, like 2500.00 (no commas).'));
            }

            if ($credit === false) {
                $check->error('credit', __('Write an amount above 0, like 2500.00 (no commas).'));
            }

            if ($owed === null && $credit === null) {
                $check->error('owed', __('Write what is owed or the credit.'));
            } elseif (is_int($owed) && is_int($credit)) {
                $check->error('credit', __('Write what is owed or the credit, not both.'));
            }

            $due = ImportValues::date($row['due_on'] ?? null, $school);

            if ($due === false) {
                $check->error('due_on', __('Not a date. Write it like :example.', ['example' => '2026-09-05']));
            } elseif ($due !== null && $credit !== null) {
                $check->error('due_on', __('Only for what is owed.'));
            } elseif ($due !== null && $year !== null && ($due < $year->starts_on->toDateString() || $due > $year->ends_on->toDateString())) {
                $check->error('due_on', __('Must be inside the school year :name.', ['name' => $year->name]));
            }

            if ($check->ok() && $student !== null) {
                if (isset($seen[$student->id])) {
                    $check->duplicate = __('The same student is in the file twice.');
                }

                $seen[$student->id] = true;
                $check->duplicate ??= $this->existing($student);

                if ($owed !== null && $due === null) {
                    $check->notes[] = __('Due today (:date).', ['date' => $today]);
                }
            }

            $checks[] = $check;
        }

        return $checks;
    }

    public function checkRun(array $rows, User $user): ?string
    {
        // The right alone is not enough: old balances change what every family owes (D108).
        if (! $this->access->isOwner($user)) {
            return __('Only the owner may import old balances.');
        }

        $year = $this->year();

        if ($year === null) {
            return __('Set the current school year first.');
        }

        if ($year->archived_at !== null) {
            return __('The current school year is archived.');
        }

        return null;
    }

    public function save(array $row, User $user): array
    {
        $school = $this->school();
        $student = $this->student($row['student_no'] ?? null, $user) ?? abort(422, __('No student with this number.'));
        $by = $this->access->membership($user)?->id;
        $owed = $this->amount($row['owed'] ?? null, $school->currency);

        if (is_int($owed)) {
            $year = $this->year() ?? abort(422, __('Set the current school year first.'));
            $due = ImportValues::date($row['due_on'] ?? null, $school) ?: Carbon::now($school->timezone)->toDateString();
            $this->charges->add($student, $year, $this->type(), (string) __('Old balance'), $owed, $due, $by);

            return ['label' => $student->fullName().' · '.__('owes').' '.Money::format($owed, $school->currency)];
        }

        $credit = $this->amount($row['credit'] ?? null, $school->currency);
        is_int($credit) || abort(422, __('Write what is owed or the credit.'));
        $this->credits->opening($student, $credit, $by);

        return ['label' => $student->fullName().' · '.__('credit').' '.Money::format($credit, $school->currency)];
    }

    /** null = empty, false = not a valid amount above 0. */
    private function amount(?string $text, string $currency): int|false|null
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        $minor = Money::parse($text, $currency);

        return $minor === null || $minor <= 0 ? false : $minor;
    }

    private function existing(Student $student): ?string
    {
        $old = StudentCharge::query()->where('student_id', $student->id)->whereNull('cancelled_at')
            ->whereHas('feeType', fn ($q) => $q->withTrashed()->where('code', self::TYPE_CODE))->exists()
            || CreditEntry::query()->where('student_id', $student->id)->where('kind', 'opening')->exists();

        return $old ? (string) __('This student already has an old balance.') : null;
    }

    private function student(?string $number, User $user): ?Student
    {
        return $number === null ? null : $this->scope->apply(Student::query(), $user)->where('student_no', $number)->first();
    }

    private function year(): ?AcademicYear
    {
        return AcademicYear::query()->where('is_current', true)->first();
    }

    /** The fee type old balances are charged as: made once, when first needed. */
    private function type(): FeeType
    {
        $type = FeeType::query()->withTrashed()->where('code', self::TYPE_CODE)->first();

        if ($type !== null && $type->trashed()) {
            $type->restore();
        }

        return $type ?? FeeType::query()->create(['name' => (string) __('Old balance'), 'code' => self::TYPE_CODE, 'sort' => 998]);
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }
}
