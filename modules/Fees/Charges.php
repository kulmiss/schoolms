<?php

declare(strict_types=1);

namespace Modules\Fees;

use App\Activity\ActivityLog;
use App\Features\Features;
use App\Models\School;
use App\Money\Money;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Fees\Models\ChargeDiscount;
use Modules\Fees\Models\FeeStructure;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;

/**
 * What students owe. A student of a class is charged every instalment of the class's fee plans
 * that is due on or after the day they joined the school year (D94). A charge is never made twice:
 * not for the same instalment, and not when the student already owes the same fee type on the same
 * day (for example after moving to another class). Charges are never deleted, only cancelled.
 */
final class Charges
{
    private const CHUNK = 500;

    public function __construct(
        private readonly Features $features,
        private readonly CurrentSchool $context,
        private readonly ActivityLog $activity,
        private readonly DiscountEngine $discounts,
        private readonly Credits $credits,
    ) {}

    /** Brings the charges of a year (or one class) up to date. Returns how many were added. */
    public function chargeYear(AcademicYear $year, ?int $classId = null): int
    {
        return $this->charge($year, $classId, null);
    }

    /** A student was put in a section: charge the plans of its class. */
    public function forEnrollment(Enrollment $enrollment): void
    {
        $schoolId = $this->context->id();
        $school = $schoolId === null ? null : School::query()->find($schoolId);
        $year = AcademicYear::query()->find($enrollment->academic_year_id);
        $section = Section::query()->find($enrollment->section_id);

        if ($school === null || $year === null || $section === null || $year->isArchived() || ! $this->features->enabled('fees', $school)) {
            return;
        }

        $this->charge($year, $section->class_id, [$enrollment->student_id]);
    }

    /**
     * @param  list<int>|null  $only  only these students
     */
    private function charge(AcademicYear $year, ?int $classId, ?array $only): int
    {
        $structures = FeeStructure::query()->with(['instalments', 'feeType'])->where('academic_year_id', $year->id)
            ->when($classId !== null, fn ($q) => $q->where('class_id', $classId))->get()->groupBy('class_id');

        if ($structures->isEmpty()) {
            return 0;
        }

        $classOfSection = Section::query()->withTrashed()->whereIn('class_id', $structures->keys()->all())->pluck('class_id', 'id');
        $places = Enrollment::query()->where('academic_year_id', $year->id)->whereNull('ends_on')
            ->whereIn('section_id', $classOfSection->keys()->all())
            ->whereIn('student_id', Student::query()->where('status', 'active')->select('id'))
            ->when($only !== null, fn ($q) => $q->whereIn('student_id', $only ?? []))
            ->get(['student_id', 'section_id']);
        $added = 0;
        $now = now();

        foreach ($places->chunk(self::CHUNK) as $chunk) {
            $ids = $chunk->pluck('student_id')->unique()->values()->all();
            // The first day of each student in this school year.
            $joined = Enrollment::query()->where('academic_year_id', $year->id)->whereIn('student_id', $ids)
                ->selectRaw('student_id, min(starts_on) as joined')->groupBy('student_id')->pluck('joined', 'student_id');
            $existing = StudentCharge::query()->where('academic_year_id', $year->id)->whereIn('student_id', $ids)
                ->get(['student_id', 'fee_instalment_id', 'fee_type_id', 'due_on', 'cancelled_at']);
            $byInstalment = [];
            $byTypeAndDay = [];

            foreach ($existing as $charge) {
                if ($charge->fee_instalment_id !== null) {
                    $byInstalment[$charge->student_id.':'.$charge->fee_instalment_id] = true;
                }

                if ($charge->cancelled_at === null) {
                    $byTypeAndDay[$charge->student_id.':'.$charge->fee_type_id.':'.$charge->due_on->toDateString()] = true;
                }
            }

            $rows = [];

            foreach ($chunk as $place) {
                $from = Carbon::parse((string) $joined->get($place->student_id))->toDateString();

                foreach ($structures->get($classOfSection->get($place->section_id)) ?? [] as $structure) {
                    foreach ($structure->instalments as $instalment) {
                        $due = $instalment->due_on->toDateString();
                        $sameDay = $place->student_id.':'.$structure->fee_type_id.':'.$due;

                        if ($due < $from || isset($byInstalment[$place->student_id.':'.$instalment->id]) || isset($byTypeAndDay[$sameDay])) {
                            continue;
                        }

                        $byInstalment[$place->student_id.':'.$instalment->id] = true;
                        $byTypeAndDay[$sameDay] = true;
                        $rows[] = ['school_id' => $year->school_id, 'ulid' => strtolower((string) Str::ulid()), 'student_id' => $place->student_id,
                            'academic_year_id' => $year->id, 'fee_type_id' => $structure->fee_type_id, 'fee_instalment_id' => $instalment->id,
                            'description' => mb_substr(($structure->feeType->name ?? '').' · '.$instalment->name, 0, 120),
                            'amount' => $instalment->amount, 'paid' => 0, 'discount' => 0, 'due_on' => $due, 'original_due_on' => $due,
                            'created_at' => $now, 'updated_at' => $now];
                    }
                }
            }

            foreach (array_chunk($rows, self::CHUNK) as $insert) {
                StudentCharge::query()->insert($insert);
            }

            // New fees get their discounts (sibling rule, scholarships) at once.
            if ($rows !== []) {
                $this->discounts->recalculate(array_values(array_unique(array_column($rows, 'student_id'))), $year->id);
            }

            $added += count($rows);
        }

        return $added;
    }

    /** A charge added by hand (D94: the office may add any fee). */
    public function add(Student $student, AcademicYear $year, FeeType $type, string $description, int $amount, string $dueOn, ?int $by): StudentCharge
    {
        $this->writable($year);
        $this->checkAmount($amount);
        $charge = StudentCharge::query()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, 'fee_type_id' => $type->id,
            'description' => $description, 'amount' => $amount, 'due_on' => $dueOn, 'original_due_on' => $dueOn, 'created_by' => $by]);
        $this->discounts->recalculate([$student->id], $year->id);
        $this->log('charge.added', $student, ['what' => ['new' => $description], 'amount' => ['new' => $this->show($amount)], 'due_on' => ['new' => $dueOn]]);

        return $charge;
    }

    /** A new due date for one student (the plan's date is kept as the original). */
    public function move(StudentCharge $charge, string $dueOn): void
    {
        $this->open($charge);
        $old = $charge->due_on->toDateString();
        $charge->update(['due_on' => $dueOn]);
        $this->log('charge.moved', $charge->student, ['what' => ['new' => $charge->description], 'due_on' => ['old' => $old, 'new' => $dueOn]]);
    }

    /** Takes a charge back: only while no cash is paid on it (credit that paid it goes back to the book). */
    public function cancel(StudentCharge $charge, string $reason, ?int $by): void
    {
        $this->open($charge);

        DB::transaction(function () use ($charge, $by, $reason): void {
            Student::query()->withTrashed()->whereKey($charge->student_id)->lockForUpdate()->first();
            // Credit that paid it goes back to the book; cash paid on it must be voided first.
            $this->credits->release([$charge->id]);

            if ((int) StudentCharge::query()->whereKey($charge->id)->lockForUpdate()->value('paid') > 0) {
                throw ValidationException::withMessages(['reason' => __('Part of this is paid. Void that receipt first.')]);
            }

            $charge->paid = 0;
            ChargeDiscount::query()->where('student_charge_id', $charge->id)->delete();
            $charge->update(['cancelled_at' => now(), 'cancelled_by' => $by, 'cancel_reason' => $reason, 'discount' => 0]);
            // A fixed discount may now go to another fee of the student.
            $this->discounts->recalculate([$charge->student_id], $charge->academic_year_id);
        });
        $this->log('charge.cancelled', $charge->student, ['what' => ['new' => $charge->description], 'amount' => ['old' => $this->show($charge->amount)],
            'reason' => ['new' => $reason]]);
    }

    public function checkAmount(int $amount): void
    {
        if ($amount <= 0 || $amount > Money::MAX) {
            throw ValidationException::withMessages(['amount' => __('Enter an amount above 0.')]);
        }
    }

    private function open(StudentCharge $charge): void
    {
        if ($charge->cancelled_at !== null) {
            throw ValidationException::withMessages(['charge' => __('This was cancelled already.')]);
        }

        $this->writable(AcademicYear::query()->findOrFail($charge->academic_year_id));
    }

    public function writable(AcademicYear $year): void
    {
        if ($year->isArchived()) {
            throw ValidationException::withMessages(['year' => __('This school year is archived. You can look, not change.')]);
        }
    }

    private function show(int $amount): string
    {
        $school = School::query()->findOrFail($this->context->idOrFail());

        return Money::format($amount, $school->currency);
    }

    /**
     * @param  array<string, array{old?: mixed, new?: mixed}>  $changes
     */
    private function log(string $action, ?Student $student, array $changes): void
    {
        $this->activity->record($action, ['type' => 'student', 'id' => $student?->ulid, 'label' => $student?->activityLabel()], $changes);
    }
}
