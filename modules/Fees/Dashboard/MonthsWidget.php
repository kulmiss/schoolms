<?php

declare(strict_types=1);

namespace Modules\Fees\Dashboard;

use App\Access\Access;
use App\Dashboard\DashboardWidget;
use App\Models\User;
use App\Stats\Stats;
use Carbon\CarbonImmutable;
use Modules\Fees\Debtors;
use Modules\Fees\Stats\FeesStats;

/** Fees received and given back per month, the last 12 months (this month so far included), as in the income report. */
final class MonthsWidget implements DashboardWidget
{
    public const MONTHS = 12;

    public function __construct(
        private readonly Access $access,
        private readonly Stats $stats,
        private readonly Debtors $debtors,
    ) {}

    public function order(): int
    {
        return 50;
    }

    public function widget(User $viewer): ?array
    {
        if (! $this->access->can($viewer, 'fees.view')) {
            return null;
        }

        $today = CarbonImmutable::parse($this->debtors->today());
        $first = $today->startOfMonth()->subMonthsNoOverflow(self::MONTHS - 1);
        $months = [];

        for ($m = $first; $m->lte($today); $m = $m->addMonthNoOverflow()) {
            $months[$m->format('Y-m')] = ['received' => 0, 'given_back' => 0];
        }

        foreach ($this->stats->daily(FeesStats::KEY, $first->toDateString(), $today->toDateString()) as $row) {
            $month = substr($row['on_date'], 0, 7);

            if ($row['dim'] === '' && isset($months[$month]) && ($row['metric'] === 'received' || $row['metric'] === 'given_back')) {
                $months[$month][$row['metric']] += $row['value'];
            }
        }

        return [
            'kind' => 'bar',
            'title' => 'fees.dash.months',
            'unit' => 'money',
            'label_type' => 'month',
            'labels' => array_keys($months),
            'series' => [
                ['key' => 'received', 'label' => 'fees.dash.received', 'values' => array_column($months, 'received')],
                ['key' => 'given_back', 'label' => 'fees.dash.givenBack', 'values' => array_column($months, 'given_back')],
            ],
            'link' => '/fees',
        ];
    }
}
