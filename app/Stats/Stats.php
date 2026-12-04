<?php

declare(strict_types=1);

namespace App\Stats;

use App\Features\Features;
use App\Models\School;
use App\Models\StatDay;
use App\Models\StatFreshDay;
use App\Tenancy\CurrentSchool;
use App\Tenancy\MissingSchoolContext;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Day totals for dashboards, read from a summary table so charts stay fast in big schools.
 *
 *  - A past day is counted once by its source and kept; it is marked fresh.
 *  - A change to a record the source watches removes the fresh mark of that day; the next read counts it again.
 *  - Today is always counted live (one day is cheap) and never kept.
 *  - Each night the last few days lose their fresh mark, a safety net for changes made without model events.
 */
final class Stats
{
    /** Given to stale(): every day of the source. */
    public const ALL_DAYS = '*';

    /** Longest range one read may ask for. */
    public const MAX_DAYS = 400;

    /** Days counted ahead every night, so a year of charts is ready (see countAhead). */
    public const AHEAD_DAYS = 366;

    /** Days counted again every night (see the stats:recount command). */
    public const RECOUNT_DAYS = 7;

    public function __construct(
        private readonly StatSources $sources,
        private readonly CurrentSchool $context,
    ) {}

    /**
     * The totals of one source from $from to $to (Y-m-d, both included), oldest first.
     * $dims keeps only some splits: exact names ("" = the whole school, "section:12"), or a name ending in "*"
     * for all that start so ("class:*"). Null: all.
     *
     * @param  list<string>|null  $dims
     * @return list<array{on_date: string, dim: string, metric: string, value: int}>
     */
    public function daily(string $key, string $from, string $to, ?array $dims = null): array
    {
        $source = $this->sources->get($key);
        [$start, $end] = $this->range($from, $to);

        foreach ($dims ?? [] as $dim) {
            // Prefixes are written in code: no LIKE wildcards inside, so no escaping is needed on any database.
            preg_match('/^[a-z0-9:]*\*?$/', $dim) === 1 || throw new InvalidArgumentException("Not a split name: [$dim].");
        }
        $school = $this->context->get() ?? throw new MissingSchoolContext;
        // Plain days only (no time zones mixed): "today" is the school's day.
        $today = CarbonImmutable::parse(CarbonImmutable::now($school->timezone)->toDateString());
        $lastPast = $end->min($today->subDay());
        $rows = [];

        if ($start->lte($lastPast)) {
            $this->freshen($source, $start, $lastPast);
            $stored = StatDay::query()->where('source', $key)->whereBetween('on_date', [$start->toDateString(), $lastPast->toDateString()])
                ->when($dims !== null, fn ($q) => $q->where(function ($q) use ($dims): void {
                    $exact = array_values(array_filter($dims ?? [], fn (string $d): bool => ! str_ends_with($d, '*')));
                    $q->whereIn('dim', $exact === [] ? ['-'] : $exact);

                    foreach ($dims ?? [] as $dim) {
                        if (str_ends_with($dim, '*')) {
                            $q->orWhere('dim', 'like', substr($dim, 0, -1).'%');
                        }
                    }
                }))
                ->orderBy('on_date')->orderBy('dim')->orderBy('metric')->toBase()->get(['on_date', 'dim', 'metric', 'value']);

            foreach ($stored as $row) {
                $rows[] = ['on_date' => self::day($row->on_date), 'dim' => (string) $row->dim, 'metric' => (string) $row->metric, 'value' => (int) $row->value];
            }
        }

        if ($start->lte($today) && $end->gte($today)) {
            // Same order as the kept days: by split, then by name.
            $live = array_values(array_filter($this->counted($source, $today->toDateString(), $today->toDateString()),
                fn (array $row): bool => $dims === null || self::matches($row['dim'], $dims)));
            usort($live, fn (array $a, array $b): int => [$a['dim'], $a['metric']] <=> [$b['dim'], $b['metric']]);
            array_push($rows, ...$live);
        }

        return $rows;
    }

    /**
     * Forget that these days of a source are up to date (a record changed). "*" forgets every day
     * (something changed the meaning of the past, e.g. what an attendance mark counts as).
     *
     * @param  list<string|DateTimeInterface|null>  $days
     */
    public function stale(string $key, int $schoolId, array $days): void
    {
        $all = in_array(self::ALL_DAYS, $days, true);
        $days = array_values(array_unique(array_map(self::day(...), array_filter($days, fn (mixed $d): bool => $d !== null && $d !== '' && $d !== self::ALL_DAYS))));

        if ($days === [] && ! $all) {
            return;
        }

        $inContext = ! $this->context->isBypassed() && $this->context->id() === $schoolId;
        $school = $inContext ? $this->context->get() : School::query()->find($schoolId);

        if ($school === null) {
            return;
        }

        // Today and later are never kept, so only past days need forgetting.
        $today = CarbonImmutable::now($school->timezone)->toDateString();
        $past = array_values(array_filter($days, fn (string $day): bool => $day < $today));

        if ($past === [] && ! $all) {
            return;
        }

        $forget = fn (): int => StatFreshDay::query()->where('source', $key)->when(! $all, fn ($q) => $q->whereIn('on_date', $past))->delete();
        $inContext ? $forget() : $this->context->runAs($school, $forget);
    }

    /** Nightly: the last days of every source are counted again on the next read. */
    public function recountRecent(): int
    {
        $school = $this->context->get() ?? throw new MissingSchoolContext;
        $today = CarbonImmutable::parse(CarbonImmutable::now($school->timezone)->toDateString());

        return StatFreshDay::query()->where('on_date', '>=', $today->subDays(self::RECOUNT_DAYS)->toDateString())->delete();
    }

    /**
     * Nightly, after recountRecent(): count ahead the last year of every source that is on for the school,
     * so the first dashboard of the day is fast. Only days not kept yet are counted.
     *
     * @return list<string> the sources counted
     */
    public function countAhead(): array
    {
        $school = $this->context->get() ?? throw new MissingSchoolContext;
        $yesterday = CarbonImmutable::parse(CarbonImmutable::now($school->timezone)->toDateString())->subDay();
        $features = app(Features::class);
        $counted = [];

        foreach ($this->sources->all() as $key => $source) {
            if ($features->enabled($source->feature(), $school)) {
                $this->daily($key, $yesterday->subDays(self::AHEAD_DAYS - 1)->toDateString(), $yesterday->toDateString());
                $counted[] = $key;
            }
        }

        return $counted;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(string $from, string $to): array
    {
        foreach ([$from, $to] as $day) {
            preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 && CarbonImmutable::createFromFormat('!Y-m-d', $day)?->toDateString() === $day
                || throw new InvalidArgumentException("Not a day: [$day].");
        }

        $start = CarbonImmutable::parse($from)->startOfDay();
        $end = CarbonImmutable::parse($to)->startOfDay();
        $start->lte($end) || throw new InvalidArgumentException('The range ends before it starts.');
        $start->diffInDays($end) < self::MAX_DAYS || throw new InvalidArgumentException('The range is too long.');

        return [$start, $end];
    }

    /** Counts and keeps the days in the range that are not fresh. */
    private function freshen(StatSource $source, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $fresh = array_map(self::day(...), StatFreshDay::query()->where('source', $source->key())
            ->whereBetween('on_date', [$start->toDateString(), $end->toDateString()])->toBase()->pluck('on_date')->all());
        $fresh = array_flip($fresh);
        $missing = [];

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            if (! isset($fresh[$day->toDateString()])) {
                $missing[] = $day->toDateString();
            }
        }

        if ($missing === []) {
            return;
        }

        // One count from the first to the last missing day: days in between that were fresh are simply counted again.
        $first = $missing[0];
        $last = $missing[count($missing) - 1];
        $rows = $this->counted($source, $first, $last);

        DB::transaction(function () use ($source, $first, $last, $rows): void {
            $now = now();
            StatDay::query()->where('source', $source->key())->whereBetween('on_date', [$first, $last])->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                StatDay::query()->insert(array_map(fn (array $row): array => $row + ['source' => $source->key(), 'created_at' => $now, 'updated_at' => $now], $chunk));
            }

            $marks = [];

            for ($day = CarbonImmutable::parse($first); $day->lte(CarbonImmutable::parse($last)); $day = $day->addDay()) {
                $marks[] = ['source' => $source->key(), 'on_date' => $day->toDateString(), 'created_at' => $now, 'updated_at' => $now];
            }

            foreach (array_chunk($marks, 500) as $chunk) {
                StatFreshDay::query()->insertOrIgnore($chunk);
            }
        });
    }

    /**
     * The source's totals, checked: days inside the range, short names, whole numbers, zeros left out.
     *
     * @return list<array{on_date: string, dim: string, metric: string, value: int}>
     */
    private function counted(StatSource $source, string $from, string $to): array
    {
        $rows = [];
        $seen = [];

        foreach ($source->compute($from, $to) as $row) {
            $day = self::day($row['on_date']);
            ($day >= $from && $day <= $to) || throw new InvalidArgumentException("Stat source [{$source->key()}] gave a day outside the range: [$day].");
            mb_strlen($row['dim']) <= 40 && $row['metric'] !== '' && mb_strlen($row['metric']) <= 30
                || throw new InvalidArgumentException("Stat source [{$source->key()}] gave a name that is too long or empty.");
            $id = $day.'|'.$row['dim'].'|'.$row['metric'];
            isset($seen[$id]) && throw new InvalidArgumentException("Stat source [{$source->key()}] gave [$id] twice.");
            $seen[$id] = true;

            if ($row['value'] !== 0) {
                $rows[] = ['on_date' => $day, 'dim' => $row['dim'], 'metric' => $row['metric'], 'value' => $row['value']];
            }
        }

        return $rows;
    }

    /**
     * @param  list<string>  $dims
     */
    private static function matches(string $dim, array $dims): bool
    {
        foreach ($dims as $wanted) {
            if (str_ends_with($wanted, '*') ? str_starts_with($dim, substr($wanted, 0, -1)) : $dim === $wanted) {
                return true;
            }
        }

        return false;
    }

    private static function day(mixed $value): string
    {
        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : substr((string) $value, 0, 10);
    }
}
