<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\Membership;
use App\Models\School;
use App\Money\Money;
use App\Settings\SchoolSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\SchoolClass;
use Modules\Academic\Models\Term;
use Modules\Fees\Charges;
use Modules\Fees\Closings;
use Modules\Fees\Credits;
use Modules\Fees\Discounts;
use Modules\Fees\FeePlans;
use Modules\Fees\Imports\OpeningBalanceImporter;
use Modules\Fees\LateFees;
use Modules\Fees\Models\FeeType;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\StudentCharge;
use Modules\Fees\Payments;
use Modules\Students\Models\Student;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Fees for a demo school (Phase 5): fee plans per class (tuition each term + an activity fee),
 * the sibling rule, a few scholarships, old balances, payments from September up to yesterday
 * (paid in full, part paid, not paid, paid ahead, extra money), late fees, a few void receipts,
 * refunds and the cashier's daily closings. Everything goes through the real fee services, on the
 * day it happens (the clock is moved for each day), so every total adds up like in a real school.
 */
final class DemoFees
{
    /** Tuition per term in Kenyan shillings; other currencies are scaled (below). */
    private const TUITION = ['kg' => 12000, 'primary' => 15000, 'secondary' => 22000, 'tuition' => 9000, 'language' => 7500,
        'computer' => 8500, 'skills' => 8000];

    private const ACTIVITY = 2000;

    /** Hundredths of this currency per Kenyan shilling, and the step amounts are rounded to. */
    private const SCALE = ['KES' => [100, 50], 'ETB' => [45, 50], 'USD' => [1, 1]];

    private Randomizer $random;

    private School $school;

    public function __construct(
        private readonly FeePlans $plans,
        private readonly Discounts $discounts,
        private readonly Charges $charges,
        private readonly Payments $payments,
        private readonly Credits $credits,
        private readonly LateFees $lateFees,
        private readonly Closings $closings,
        private readonly SchoolSettings $settings,
    ) {}

    /**
     * @param  list<Membership>  $cashiers  who takes the money (each closes their own days)
     * @return array{charges: int, payments: int}
     */
    public function fill(School $school, AcademicYear $year, array $cashiers, Membership $owner, int $seed): array
    {
        $this->random = new Randomizer(new Mt19937($seed + 31));
        $this->school = $school;
        $today = Carbon::now($school->timezone)->toDateString();
        $decider = $owner;
        $owner = $owner->id;

        $this->settings->update(['fees.late_fee_kind' => 'percent', 'fees.late_fee_value' => 200, 'fees.late_fee_grace_days' => 7]);
        $tuition = FeeType::query()->create(['name' => 'Tuition', 'code' => 'TUI', 'sort' => 1]);
        $activity = FeeType::query()->create(['name' => 'Activity fee', 'code' => 'ACT', 'sort' => 2]);
        FeeType::query()->create(['name' => 'Transport', 'code' => 'BUS', 'sort' => 3]);

        $terms = Term::query()->where('academic_year_id', $year->id)->orderBy('starts_on')->get();
        $first = CarbonImmutable::parse($terms->firstOrFail()->starts_on);

        foreach (SchoolClass::query()->orderBy('sort')->get() as $class) {
            $perTerm = $this->money(self::TUITION[$class->level] ?? 10000);
            $this->plans->save($year, $class, $tuition, array_values($terms->map(fn (Term $t): array => ['id' => null,
                'name' => $t->name, 'amount' => $perTerm, 'due_on' => CarbonImmutable::parse($t->starts_on)->addDays(7)->toDateString()])->all()));
            $this->plans->save($year, $class, $activity, [['id' => null, 'name' => 'This year', 'amount' => $this->money(self::ACTIVITY),
                'due_on' => $first->addDays(21)->toDateString()]]);
        }

        // Approved once by the owner, then automatic (D93).
        $this->discounts->setSiblingRule(1000, 1500, 2000, [$tuition->id], $owner);
        $students = array_values(Student::query()->where('status', 'active')->orderBy('id')->get()->all());

        foreach ($students as $i => $student) {
            if ($i % 37 === 5) {
                $this->discounts->give($student, $year, 'Academic scholarship', 'percent', 5000, [$tuition->id], 'Top of the class last year', $owner);
            } elseif ($i % 71 === 9) {
                $this->discounts->give($student, $year, 'Bursary', 'fixed', $this->money(5000), [$tuition->id, $activity->id], 'Family hardship', $owner);
            }
        }

        $this->oldBalances($students, $year, $first->toDateString(), $owner);
        $count = $this->takePayments($students, $cashiers, $first, $today);
        $this->extras($cashiers[0], $decider, $today);

        // Late fees as the hourly job would have added them by today.
        $this->lateFees->apply($school);
        $this->closeDays($cashiers, $today);

        return ['charges' => StudentCharge::query()->count(), 'payments' => $count];
    }

    /**
     * Old balances from the school's previous system: some students owe from before, a few have credit.
     *
     * @param  list<Student>  $students
     */
    private function oldBalances(array $students, AcademicYear $year, string $firstDay, int $by): void
    {
        $type = FeeType::query()->create(['name' => 'Old balance', 'code' => OpeningBalanceImporter::TYPE_CODE, 'sort' => 998]);

        foreach ($students as $i => $student) {
            if ($i % 29 === 3) {
                $this->charges->add($student, $year, $type, 'Old balance', $this->money(500 * $this->random->getInt(2, 12)), $firstDay, $by);
            } elseif ($i % 97 === 11) {
                $this->credits->opening($student, $this->money(1000 * $this->random->getInt(1, 4)), $by);
            }
        }
    }

    /**
     * Each student pays in their own way; payments happen on their day, oldest fee first.
     *
     * @param  list<Student>  $students
     * @param  list<Membership>  $cashiers
     */
    private function takePayments(array $students, array $cashiers, CarbonImmutable $first, string $today): int
    {
        $last = CarbonImmutable::parse($today)->subDay();
        $days = max(1, (int) $first->diffInDays($last));
        $plan = [];

        foreach ($students as $student) {
            $roll = $this->random->getInt(1, 100);
            // How much of what is due by then they pay, in hundredths; how many payments.
            [$share, $times] = match (true) {
                $roll <= 55 => [100, $this->random->getInt(1, 2)],
                $roll <= 75 => [$this->random->getInt(30, 80), $this->random->getInt(1, 2)],
                $roll <= 88 => [0, 0],
                $roll <= 95 => [200, 1],
                default => [100, 1],
            };

            // Any school day from the first day to yesterday; a second payment comes after the first.
            $picked = [];

            for ($n = 1; $n <= $times; $n++) {
                $picked[] = $this->random->getInt(0, $days);
            }

            sort($picked);

            foreach ($picked as $i => $offset) {
                $n = $i + 1;
                $on = $first->addDays($offset);
                $on = $on > $last ? $last : $on;
                $plan[] = ['on' => $on->toDateString(), 'student' => $student, 'share' => $share, 'part' => $n, 'times' => $times,
                    'method' => ['cash', 'cash', 'cash', 'mobile', 'mobile', 'bank'][$this->random->getInt(0, 5)],
                    'cashier' => $cashiers[$this->random->getInt(0, count($cashiers) - 1)]];
            }
        }

        usort($plan, fn (array $a, array $b): int => [$a['on'], $a['student']->id] <=> [$b['on'], $b['student']->id]);
        $count = 0;

        foreach ($plan as $p) {
            $count += $this->onDay($p['on'], function () use ($p): int {
                $owed = $this->dueBy($p['student']->id, CarbonImmutable::parse($p['on'])->addDays($p['share'] === 200 ? 400 : 20)->toDateString());
                $amount = intdiv($owed * min(100, $p['share']) * $p['part'], 100 * $p['times']) - $this->paidSoFar($p['student']->id);
                $amount = $this->round($amount);

                if ($amount <= 0) {
                    return 0;
                }

                $this->payments->take($p['student'], $amount, $p['method'], $p['method'] === 'cash' ? null : strtoupper(substr($p['method'], 0, 1)).$this->random->getInt(100000, 999999),
                    $p['on'], null, null, $p['cashier']->id);

                return 1;
            });
        }

        return $count;
    }

    /** Extra money (kept as credit, refused and given back, one still waiting), void receipts and a refund request. */
    private function extras(Membership $cashier, Membership $owner, string $today): void
    {
        $lastWeek = CarbonImmutable::parse($today)->subDays(7)->toDateString();
        $paidUp = Student::query()->where('status', 'active')->whereNotIn('id', StudentCharge::query()->whereNull('cancelled_at')
            ->whereRaw('amount > discount + paid')->where('due_on', '<', $today)->select('student_id'))->orderBy('id')->limit(4)->get()->all();

        foreach ($paidUp as $i => $student) {
            $this->onDay($lastWeek, function () use ($i, $student, $cashier, $owner, $lastWeek): void {
                $owed = $this->dueBy($student->id, '2999-12-31') - $this->paidSoFar($student->id);
                $payment = $this->payments->take($student, $owed + $this->money(1000), 'cash', null, $lastWeek, 'Paid for next year too', null, $cashier->id, true);

                match ($i) {
                    0, 1 => $this->credits->approveAdvance($payment, $owner->id),
                    2 => $this->credits->markPaid($this->credits->refuseAdvance($payment, 'Parent asked for it back', $owner->id), 'cash', null, $lastWeek, $cashier->id),
                    default => null, // waits for the owner: something to try in "Waiting"
                };
            });
        }

        // A credit given back is asked for (waits for the owner).
        if (isset($paidUp[0])) {
            $this->credits->requestRefund($paidUp[0], $this->money(500), 'Moving to another town', $cashier->id);
        }

        // Receipts typed by mistake, voided with a reason.
        foreach (Payment::query()->whereNull('voided_at')->where('advance', 0)->orderBy('id')->limit(3)->get() as $payment) {
            $this->payments->void($payment, 'Typed for the wrong student', $cashier->id);
        }
    }

    /**
     * The first cashier closes each of the last three weeks' days; one day short, one over;
     * yesterday is left open (the closings list shows it as not closed).
     *
     * @param  list<Membership>  $cashiers
     */
    private function closeDays(array $cashiers, string $today): void
    {
        $from = CarbonImmutable::parse($today)->subDays(21);
        $yesterday = CarbonImmutable::parse($today)->subDay()->toDateString();

        foreach ($cashiers as $c => $cashier) {
            $day = $from;
            $n = 0;

            while ($day->toDateString() < $yesterday) {
                $date = $day->toDateString();
                $expected = $this->closings->totals($cashier->id, $date);

                if ($expected['receipts'] > 0) {
                    $n++;
                    $off = $c === 0 && $n === 2 ? -$this->money(50) : ($c === 0 && $n === 4 ? $this->money(20) : 0);
                    $counted = max(0, $expected['expected_cash'] + $off);
                    $this->onDay($date, fn () => $this->closings->close($cashier->id, $date, $counted,
                        $counted === $expected['expected_cash'] ? null : ($off < 0 ? 'Gave too much change' : 'A parent left the change')), '18:00');
                }

                $day = $day->addDay();
            }
        }
    }

    /** Fees due by a day (not cancelled), after discounts. */
    private function dueBy(int $studentId, string $day): int
    {
        return (int) StudentCharge::query()->where('student_id', $studentId)->whereNull('cancelled_at')->whereDate('due_on', '<=', $day)
            ->sum(DB::raw('cast(amount as signed) - discount'));
    }

    private function paidSoFar(int $studentId): int
    {
        return (int) StudentCharge::query()->where('student_id', $studentId)->whereNull('cancelled_at')->sum('paid');
    }

    /**
     * Runs on that school day, at that local time (the clock is put back after).
     *
     * @template T
     *
     * @param  callable(): T  $run
     * @return T
     */
    private function onDay(string $day, callable $run, string $time = '10:00'): mixed
    {
        $before = Carbon::getTestNow();
        $beforeImmutable = CarbonImmutable::getTestNow();
        $at = CarbonImmutable::parse("$day $time", $this->school->timezone);
        Carbon::setTestNow($at);
        CarbonImmutable::setTestNow($at);

        try {
            return $run();
        } finally {
            Carbon::setTestNow($before);
            CarbonImmutable::setTestNow($beforeImmutable);
        }
    }

    /** Kenyan shillings to this school's money, in minor units, rounded to a neat step. */
    private function money(int $kes): int
    {
        [$hundredths, $step] = self::SCALE[$this->school->currency] ?? [1, 1];
        $whole = intdiv($kes * $hundredths + 50, 100);
        $whole = max($step, intdiv($whole + intdiv($step, 2), $step) * $step);

        return $whole * $this->unit();
    }

    /** Payments in whole units (no cents), like most parents pay. */
    private function round(int $minor): int
    {
        return intdiv($minor, $this->unit()) * $this->unit();
    }

    /** Minor units in one whole unit of the school's money. */
    private function unit(): int
    {
        return 10 ** Money::decimals($this->school->currency);
    }
}
