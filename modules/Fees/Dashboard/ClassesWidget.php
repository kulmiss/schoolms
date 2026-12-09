<?php

declare(strict_types=1);

namespace Modules\Fees\Dashboard;

use App\Access\Access;
use App\Dashboard\DashboardWidget;
use App\Models\User;

/** This school year's fees per class: collected and still owed (same numbers as "Collected vs owed"). */
final class ClassesWidget implements DashboardWidget
{
    public function __construct(
        private readonly Access $access,
        private readonly FeesBoard $board,
    ) {}

    public function order(): int
    {
        return 60;
    }

    public function widget(User $viewer): ?array
    {
        if (! $this->access->can($viewer, 'fees.view')) {
            return null;
        }

        $classes = $this->board->thisYear($viewer)['classes'] ?? [];

        if ($classes === []) {
            return null;
        }

        return [
            'kind' => 'bar',
            'title' => 'fees.dash.byClass',
            'unit' => 'money',
            'label_type' => 'text',
            'stacked' => true,
            'labels' => array_map(fn (array $c): string => $c['name'] ?? '—', $classes),
            'series' => [
                ['key' => 'collected', 'label' => 'fees.dash.collected', 'values' => array_column($classes, 'collected')],
                ['key' => 'owed', 'label' => 'fees.dash.owed', 'values' => array_map(fn (array $c): int => max(0, $c['owed']), $classes)],
            ],
            'link' => '/fees',
        ];
    }
}
