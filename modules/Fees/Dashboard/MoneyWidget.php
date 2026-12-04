<?php

declare(strict_types=1);

namespace Modules\Fees\Dashboard;

use App\Access\Access;
use App\Dashboard\DashboardWidget;
use App\Models\User;
use App\Stats\Stats;
use Carbon\CarbonImmutable;
use Modules\Academic\Models\AcademicYear;
use Modules\Fees\Collection;
use Modules\Fees\Debtors;
use Modules\Fees\Stats\FeesStats;

/** Fees at a glance (fees.view): received today and in the last 30 days, the share of this year's fees collected, overdue now. */
final class MoneyWidget implements DashboardWidget
{
    public function __construct(
        private readonly Access $access,
        private readonly Stats $stats,
        private readonly Collection $collection,
        private readonly Debtors $debtors,
    ) {}

    public function order(): int
    {
        return 40;
    }

    public function widget(User $viewer): ?array
    {
        if (! $this->access->can($viewer, 'fees.view')) {
            return null;
        }

        $today = $this->debtors->today();
        $from = CarbonImmutable::parse($today)->subDays(29)->toDateString();
        $todayTotal = $monthTotal = 0;

        foreach ($this->stats->daily(FeesStats::KEY, $from, $today) as $row) {
            if ($row['dim'] === '' && $row['metric'] === 'received') {
                $monthTotal += $row['value'];
                $todayTotal += $row['on_date'] === $today ? $row['value'] : 0;
            }
        }

        $year = AcademicYear::query()->where('is_current', true)->first();
        $totals = $year === null ? null : $this->collection->forYear($viewer, $year, $today)['totals'];
        // Share collected with one decimal, half up in whole numbers (as "Collected vs owed"); null when nothing is charged yet.
        $share = $totals === null || $totals['charged'] <= 0 ? null : intdiv($totals['collected'] * 2000 + $totals['charged'], 2 * $totals['charged']) / 10;
        $overdue = $totals['overdue'] ?? 0;

        return [
            'kind' => 'stats',
            'title' => 'fees.dash.title',
            'items' => [
                ['label' => 'fees.dash.today', 'value' => $todayTotal, 'unit' => 'money', 'link' => '/fees'],
                ['label' => 'fees.dash.last30', 'value' => $monthTotal, 'unit' => 'money'],
                ['label' => 'fees.dash.collectedShare', 'value' => $share, 'unit' => 'percent'],
                ['label' => 'fees.dash.overdue', 'value' => $overdue, 'unit' => 'money', 'tone' => $overdue > 0 ? 'bad' : 'good', 'link' => '/fees'],
            ],
        ];
    }
}
