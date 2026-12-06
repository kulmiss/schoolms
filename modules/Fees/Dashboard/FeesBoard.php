<?php

declare(strict_types=1);

namespace Modules\Fees\Dashboard;

use App\Dashboard\DashboardMemo;
use App\Models\User;
use Modules\Academic\Models\AcademicYear;
use Modules\Fees\Collection;
use Modules\Fees\Debtors;

/** This school year's "Collected vs owed", worked out once per dashboard and shared by the fees boxes. */
final class FeesBoard
{
    public function __construct(
        private readonly Collection $collection,
        private readonly Debtors $debtors,
        private readonly DashboardMemo $memo,
    ) {}

    /**
     * @return array<string, mixed>|null null when there is no current school year
     */
    public function thisYear(User $viewer): ?array
    {
        $today = $this->debtors->today();

        return $this->memo->remember('fees.year|'.$viewer->id.'|'.$today, function () use ($viewer, $today): ?array {
            $year = AcademicYear::query()->where('is_current', true)->first();

            return $year === null ? null : $this->collection->forYear($viewer, $year, $today);
        });
    }

    public function today(): string
    {
        return $this->debtors->today();
    }
}
