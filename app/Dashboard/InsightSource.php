<?php

declare(strict_types=1);

namespace App\Dashboard;

use App\Models\User;

/**
 * Lines for the "Insights" box, made by a module from its own data (e.g. "5 students dropping in Maths").
 * Each source decides who sees what: teachers their own classes, leaders the whole school (D165).
 */
interface InsightSource
{
    /**
     * Label: a translation key; params: the values put into it.
     *
     * @return list<array{label: string, params: array<string, string|int>, tone: 'good'|'warn'|'bad'|'muted', link?: string}>
     */
    public function insights(User $viewer): array;
}
