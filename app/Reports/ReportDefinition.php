<?php

declare(strict_types=1);

namespace App\Reports;

use App\Models\User;

/**
 * A ready-made report made by a module. Texts are translated on the server (they go into the files too).
 * The report checks nothing about rights itself: the catalog asks permission() first, and build() may narrow
 * further (e.g. the owner only).
 */
interface ReportDefinition
{
    /** e.g. "fees.debtors" */
    public function key(): string;

    /** The module that must be on. */
    public function feature(): string;

    /** The right needed to see it. */
    public function permission(): string;

    /** May this person run it (beyond the right)? */
    public function allows(User $viewer): bool;

    public function title(): string;

    public function description(): string;

    /**
     * The choices it takes: "range" (from, to; at most a year) and/or "section".
     *
     * @return list<'range'|'section'>
     */
    public function filters(): array;

    public function build(User $viewer, ReportFilters $filters): ReportTable;
}
