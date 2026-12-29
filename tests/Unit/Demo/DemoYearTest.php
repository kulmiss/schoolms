<?php

declare(strict_types=1);

namespace Tests\Unit\Demo;

use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoYear;
use PHPUnit\Framework\TestCase;

final class DemoYearTest extends TestCase
{
    public function test_the_demo_years_move_on_every_11_september_from_2027(): void
    {
        foreach ([
            '2026-09-10' => -1, '2026-09-11' => 0, '2026-12-30' => 0, '2027-07-31' => 0,
            '2027-09-10' => 0, '2027-09-11' => 1, '2028-02-29' => 1, '2031-10-01' => 5,
        ] as $today => $shift) {
            $this->assertSame($shift, DemoYear::for(CarbonImmutable::parse($today))->shift, $today);
        }
    }

    public function test_nothing_changes_in_the_written_school_year(): void
    {
        $year = new DemoYear(0);

        $this->assertSame(['2026/2027', '2026-09-01', '2027-07-31'], $year->year(['2026/2027', '2026-09-01', '2027-07-31']));
        $this->assertSame([['Easter break', '2026-04-02', '2026-04-10']], $year->holidays([['Easter break', '2026-04-02', '2026-04-10', 'easter']]));
    }

    public function test_years_names_and_fixed_holidays_move_by_whole_years(): void
    {
        $year = new DemoYear(2);

        $this->assertSame(['2028/2029', '2028-09-01', '2029-07-31'], $year->year(['2026/2027', '2026-09-01', '2027-07-31']));
        $this->assertSame(['2021 E.C.', '2027-09-11', '2028-07-07'], $year->year(['2019 E.C.', '2025-09-11', '2026-07-07']));
        $this->assertSame([['Christmas break', '2028-12-14', '2029-01-01']], $year->holidays([['Christmas break', '2026-12-14', '2027-01-01']]));
        // 29 February does not exist in 2029: it stays in February.
        $this->assertSame('2029-02-28', (new DemoYear(1))->date('2028-02-29'));
    }

    public function test_feasts_are_worked_out_again_with_the_same_days_around_them(): void
    {
        $year = new DemoYear(1);

        // Easter 2026: 5 April (break 2–10 April); Easter 2027: 28 March.
        $this->assertSame([['Easter break', '2027-03-25', '2027-04-02']], $year->holidays([['Easter break', '2026-04-02', '2026-04-10', 'easter']]));
        // Ethiopian Easter 2026: 12 April (break 10–13); 2027: 2 May.
        $this->assertSame([['Easter break', '2027-04-30', '2027-05-03']], $year->holidays([['Easter break', '2026-04-10', '2026-04-13', 'orthodox-easter']]));
        // Eid al-Fitr 2026: 20 March (break 19–23); 2027: 9 March. Eid al-Adha 2026: 27 May; 2027: 16 May.
        $this->assertSame(
            [['Eid break', '2027-03-08', '2027-03-12'], ['Eid break', '2027-05-15', '2027-05-19']],
            $year->holidays([['Eid break', '2026-03-19', '2026-03-23', 'eid-fitr'], ['Eid break', '2026-05-26', '2026-05-30', 'eid-adha']]),
        );
    }

    public function test_easter_dates_are_right(): void
    {
        $western = ['2024-03-31', '2025-04-20', '2026-04-05', '2027-03-28', '2028-04-16', '2030-04-21', '2035-03-25'];
        $orthodox = ['2024-05-05', '2025-04-20', '2026-04-12', '2027-05-02', '2028-04-16', '2030-04-28', '2035-04-29'];

        foreach ([2024, 2025, 2026, 2027, 2028, 2030, 2035] as $i => $y) {
            $this->assertSame($western[$i], DemoYear::westernEaster($y)->toDateString(), "Easter $y");
            $this->assertSame($orthodox[$i], DemoYear::orthodoxEaster($y)->toDateString(), "Orthodox Easter $y");
        }
    }
}
