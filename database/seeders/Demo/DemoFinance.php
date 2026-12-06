<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\Membership;
use App\Models\School;
use App\Models\User;
use App\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\Finance\Ledger;
use Modules\Finance\Models\FinanceCategory;
use Modules\Finance\Models\FinanceEntry;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * A year of expenses and other income for a demo school (Phase 5): salaries, rent, electricity,
 * supplies and more every month, some donations and uniform sales, and one entry voided.
 * Recorded through the real log, so the income vs expenses report has a full year.
 */
final class DemoFinance
{
    /** Monthly amounts in Kenyan shillings for a school of 800 students; scaled by size and currency. */
    private const MONTHLY = ['Salaries' => 1800000, 'Rent' => 250000, 'Electricity and water' => 45000];

    /** Hundredths of this currency per Kenyan shilling. */
    private const SCALE = ['KES' => 100, 'ETB' => 45, 'USD' => 1];

    private Randomizer $random;

    private School $school;

    /** School size against 800 students, in thousandths. */
    private int $size = 1000;

    public function __construct(
        private readonly Ledger $ledger,
    ) {}

    public function fill(School $school, User $owner, Membership $by, int $students, int $seed): int
    {
        $this->random = new Randomizer(new Mt19937($seed + 47));
        $this->school = $school;
        $this->size = max(150, intdiv($students * 1000, 800));
        $this->ledger->ensureDefaults();
        $category = fn (string $name): FinanceCategory => FinanceCategory::query()->where('name', $name)->firstOrFail();
        $today = CarbonImmutable::parse(Carbon::now($school->timezone)->toDateString());
        $count = 0;
        $record = function (string $kind, string $name, int $kes, string $on, string $method, ?string $party, ?string $note = null) use ($category, $owner, $by, &$count): FinanceEntry {
            $count++;

            return $this->ledger->record(['kind' => $kind, 'category' => $category($name), 'amount' => $this->money($kes), 'happened_on' => $on,
                'method' => $method, 'reference' => $method === 'cash' ? null : 'REF'.$this->random->getInt(10000, 99999), 'party' => $party,
                'note' => $note], null, $owner, $by->id);
        };

        // From the first day of the month eleven months ago to today.
        $month = $today->startOfMonth()->subMonthsNoOverflow(11);

        while ($month <= $today) {
            $day = fn (int $d): string => min($month->addDays($d - 1)->toDateString(), $today->toDateString());

            foreach (self::MONTHLY as $name => $kes) {
                if ($month->addDays(24) <= $today || $name !== 'Salaries') {
                    $record('expense', $name, $this->scaled($kes), $day($name === 'Salaries' ? 25 : 5), $name === 'Salaries' ? 'bank' : 'mobile',
                        $name === 'Rent' ? 'Landlord' : null);
                }
            }

            for ($i = 0, $n = $this->random->getInt(2, 4); $i < $n; $i++) {
                $record('expense', ['Teaching supplies', 'Repairs', 'Transport', 'Food'][$this->random->getInt(0, 3)],
                    $this->scaled($this->random->getInt(30, 220) * 100), $day($this->random->getInt(1, 27)), 'cash', null);
            }

            $record('income', 'Uniform and book sales', $this->scaled($this->random->getInt(80, 300) * 100), $day(10), 'cash', null);

            if ($this->random->getInt(1, 4) === 1) {
                $record('income', 'Donations', $this->scaled($this->random->getInt(5, 40) * 1000), $day(15), 'bank', 'Parents association');
            }

            $month = $month->addMonthNoOverflow();
        }

        // One typed twice, voided with a reason.
        $twice = $record('expense', 'Teaching supplies', 3500, $today->subDays(3)->toDateString(), 'cash', null, 'Chalk and markers');
        $this->ledger->void($twice, 'Typed twice', $by->id);

        return $count;
    }

    private function scaled(int $kes): int
    {
        return intdiv($kes * $this->size + 50_000, 100_000) * 100;
    }

    /** Kenyan shillings to this school's money, in minor units (whole units, no cents). */
    private function money(int $kes): int
    {
        $whole = max(1, intdiv($kes * (self::SCALE[$this->school->currency] ?? 1) + 50, 100));

        return $whole * 10 ** Money::decimals($this->school->currency);
    }
}
