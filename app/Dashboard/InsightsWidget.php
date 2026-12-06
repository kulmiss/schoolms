<?php

declare(strict_types=1);

namespace App\Dashboard;

use App\Models\User;
use App\Tenancy\CurrentSchool;

/** The "Insights" box: every line the modules that are on have for this person; hidden when there are none. */
final class InsightsWidget implements DashboardWidget
{
    public function __construct(private readonly InsightSources $sources, private readonly CurrentSchool $context) {}

    public function order(): int
    {
        return 1;
    }

    public function widget(User $viewer): ?array
    {
        $school = $this->context->get();

        if ($school === null) {
            return null;
        }

        $rows = [];

        foreach ($this->sources->for($school) as $source) {
            array_push($rows, ...$source->insights($viewer));
        }

        // Most serious first, then in the order the modules gave them.
        $weight = ['bad' => 0, 'warn' => 1, 'good' => 2, 'muted' => 3];
        $order = [];

        foreach ($rows as $i => $row) {
            $order[$i] = [$weight[$row['tone']], $i];
        }

        uksort($rows, fn (int $a, int $b): int => $order[$a] <=> $order[$b]);

        return $rows === [] ? null : ['kind' => 'list', 'title' => 'dashboard.insights', 'rows' => array_values($rows)];
    }
}
