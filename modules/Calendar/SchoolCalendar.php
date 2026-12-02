<?php

declare(strict_types=1);

namespace Modules\Calendar;

use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Modules\Calendar\Models\Holiday;

/**
 * Is the school open on a day? Closed on its weekend days and on holidays
 * (for every branch, or for the given branch). Used by attendance and fees.
 */
final class SchoolCalendar
{
    public function __construct(private readonly CurrentSchool $context) {}

    /** Today's date where the school is ("YYYY-MM-DD"), not where the server is. */
    public function today(): string
    {
        return CarbonImmutable::now($this->timezone())->toDateString();
    }

    /** The school's time zone (UTC outside a school). */
    public function timezone(): string
    {
        return $this->context->get()->timezone ?? 'UTC';
    }

    public function isWeekend(string $isoDay): bool
    {
        $school = $this->context->get();
        $weekend = $school === null ? [] : ($school->weekend_days ?? []);

        return in_array(CarbonImmutable::parse($isoDay)->dayOfWeek, $weekend, true);
    }

    public function holidayOn(string $isoDay, ?int $branchId = null): ?Holiday
    {
        return Holiday::query()
            ->where('starts_on', '<=', $isoDay)
            ->where('ends_on', '>=', $isoDay)
            ->where(fn ($q) => $q->whereNull('branch_id')->when($branchId !== null, fn ($b) => $b->orWhere('branch_id', $branchId)))
            ->orderBy('starts_on')
            ->first();
    }

    public function isOpen(string $isoDay, ?int $branchId = null): bool
    {
        return ! $this->isWeekend($isoDay) && $this->holidayOn($isoDay, $branchId) === null;
    }

    /**
     * "Is it open?" for many branches on one day, asking the database once
     * (for overviews of every class).
     *
     * @return \Closure(?int): bool branch id (null = main) => open
     */
    public function openOnDay(string $isoDay): \Closure
    {
        if ($this->isWeekend($isoDay)) {
            return fn (?int $branch): bool => false;
        }

        $holidays = Holiday::query()->where('starts_on', '<=', $isoDay)->where('ends_on', '>=', $isoDay)->pluck('branch_id');
        $everywhere = $holidays->contains(null);
        $branches = $holidays->filter()->map(fn ($id): int => (int) $id)->all();

        return fn (?int $branch): bool => ! $everywhere && ($branch === null || ! in_array($branch, $branches, true));
    }

    /**
     * Open days in a range (both ends included), for counting school days.
     *
     * @return list<string>
     */
    public function openDaysBetween(string $from, string $to, ?int $branchId = null): array
    {
        $holidays = Holiday::query()
            ->where('starts_on', '<=', $to)
            ->where('ends_on', '>=', $from)
            ->where(fn ($q) => $q->whereNull('branch_id')->when($branchId !== null, fn ($b) => $b->orWhere('branch_id', $branchId)))
            ->get(['starts_on', 'ends_on']);

        $days = [];

        for ($day = CarbonImmutable::parse($from); $day->toDateString() <= $to; $day = $day->addDay()) {
            $iso = $day->toDateString();
            $closed = $this->isWeekend($iso) || $holidays->contains(
                fn (Holiday $h): bool => $h->starts_on->toDateString() <= $iso && $h->ends_on->toDateString() >= $iso,
            );

            if (! $closed) {
                $days[] = $iso;
            }
        }

        return $days;
    }
}
