<?php

declare(strict_types=1);

namespace App\Stats;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * A module's day totals for dashboards. Stats calls compute() for days it has no fresh totals for,
 * always inside the school's context, and marks days stale when a watched record changes.
 */
interface StatSource
{
    /** Short key, e.g. "attendance". */
    public function key(): string;

    /** The module or feature that must be on. */
    public function feature(): string;

    /**
     * Totals of each day from $from to $to (Y-m-d, both included). Leave out zeros.
     *
     * @return iterable<array{on_date: string, dim: string, metric: string, value: int}>
     */
    public function compute(string $from, string $to): iterable;

    /**
     * The records whose changes alter totals, with the days (Y-m-d) a change touches.
     * Return the old and the new day when a record moves to another day, or Stats::ALL_DAYS when the
     * change alters every day (e.g. what a mark counts as).
     *
     * @return array<class-string<Model>, Closure(Model): list<string|null>>
     */
    public function watches(): array;
}
