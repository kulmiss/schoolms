<?php

declare(strict_types=1);

namespace Tests\Feature\Stats;

use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\School;
use App\Models\StatDay;
use App\Models\StatFreshDay;
use App\Stats\Stats;
use App\Stats\StatSource;
use App\Stats\StatSources;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/** The summary table behind dashboards: count once, keep, count again when told, today always live. */
final class StatsTest extends TestCase
{
    use RefreshDatabase;

    private FakeSource $source;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();
        // Wednesday 21 October 2026, 01:30 in Nairobi (still 20 October in UTC).
        $this->travelTo(CarbonImmutable::parse('2026-10-21 01:30:00', 'Africa/Nairobi'));
        $this->source = new FakeSource;
        $this->app->instance(FakeSource::class, $this->source);
        $this->app->make(StatSources::class)->register(FakeSource::class);
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi']);
    }

    /**
     * @return list<array{on_date: string, dim: string, metric: string, value: int}>
     */
    private function read(string $from, string $to, ?School $school = null): array
    {
        return $this->inSchool($school ?? $this->school, fn (): array => app(Stats::class)->daily('fake', $from, $to));
    }

    public function test_past_days_are_counted_once_and_today_is_always_live(): void
    {
        $this->source->values = ['2026-10-19' => 5, '2026-10-20' => 7, '2026-10-21' => 2];

        $rows = $this->read('2026-10-18', '2026-10-21');
        $this->assertSame([
            ['on_date' => '2026-10-19', 'dim' => '', 'metric' => 'count', 'value' => 5],
            ['on_date' => '2026-10-20', 'dim' => '', 'metric' => 'count', 'value' => 7],
            ['on_date' => '2026-10-21', 'dim' => '', 'metric' => 'count', 'value' => 2],
        ], $rows, 'Zero days (18 October) are left out; today (21 October in Nairobi) is in.');
        $this->assertSame([['2026-10-18', '2026-10-20'], ['2026-10-21', '2026-10-21']], $this->source->calls);

        // Kept: the past is not counted again, even when the records changed without telling; today is.
        $this->source->values = ['2026-10-19' => 50, '2026-10-20' => 70, '2026-10-21' => 3];
        $this->assertSame([5, 7, 3], array_column($this->read('2026-10-18', '2026-10-21'), 'value'));
        $this->assertSame([['2026-10-21', '2026-10-21']], array_slice($this->source->calls, 2));
        $this->inSchool($this->school, function (): void {
            $this->assertSame(['2026-10-18', '2026-10-19', '2026-10-20'], StatFreshDay::query()->orderBy('on_date')->pluck('on_date')->map(fn ($d): string => substr((string) $d, 0, 10))->all());
            $this->assertSame(2, StatDay::query()->count(), 'Today is never kept.');
        });

        // Future days have nothing; a range only in the future asks the source nothing.
        $this->assertSame([], $this->read('2026-10-22', '2026-10-30'));
        $this->assertCount(3, $this->source->calls);
    }

    public function test_a_stale_day_is_counted_again_and_only_the_missing_span(): void
    {
        $this->source->values = ['2026-10-10' => 1, '2026-10-15' => 2, '2026-10-19' => 3];
        $this->read('2026-10-10', '2026-10-19');
        $this->source->values = ['2026-10-10' => 10, '2026-10-15' => 20, '2026-10-19' => 30];
        $this->source->calls = [];

        // Today and the future are never kept: forgetting them asks nothing.
        $this->inSchool($this->school, fn () => app(Stats::class)->stale('fake', $this->school->id, ['2026-10-21', '2026-10-25', null, '']));
        $this->assertSame([1, 2, 3], array_column($this->read('2026-10-10', '2026-10-19'), 'value'));
        $this->assertSame([], $this->source->calls);

        // 15 October changed (told from outside the school's context, as a queued job would).
        app(Stats::class)->stale('fake', $this->school->id, [CarbonImmutable::parse('2026-10-15'), '2026-10-15 00:00:00']);
        $this->assertSame([1, 20, 3], array_column($this->read('2026-10-10', '2026-10-19'), 'value'));
        $this->assertSame([['2026-10-15', '2026-10-15']], $this->source->calls);

        // Two days apart: counted from the first to the last in one go.
        $this->inSchool($this->school, fn () => app(Stats::class)->stale('fake', $this->school->id, ['2026-10-10', '2026-10-19']));
        $this->assertSame([10, 20, 30], array_column($this->read('2026-10-10', '2026-10-19'), 'value'));
        $this->assertSame(['2026-10-10', '2026-10-19'], $this->source->calls[1]);
        $this->inSchool($this->school, fn () => $this->assertSame(3, StatDay::query()->count(), 'No twin rows after counting again.'));
    }

    public function test_each_school_has_its_own_totals(): void
    {
        $other = $this->makeSchool(['timezone' => 'Africa/Nairobi']);
        $this->source->values = ['2026-10-19' => 4];
        $this->read('2026-10-19', '2026-10-19');
        $this->source->values = ['2026-10-19' => 9];
        $this->assertSame([9], array_column($this->read('2026-10-19', '2026-10-19', $other), 'value'), 'The other school counts its own.');
        $this->assertSame([4], array_column($this->read('2026-10-19', '2026-10-19'), 'value'));

        // Forgetting a day in one school leaves the other school's day alone.
        app(Stats::class)->stale('fake', $other->id, ['2026-10-19']);
        $this->inSchool($this->school, fn () => $this->assertSame(1, StatFreshDay::query()->count()));
        $this->inSchool($other, fn () => $this->assertSame(0, StatFreshDay::query()->count()));
    }

    public function test_the_nightly_recount_forgets_the_last_seven_days(): void
    {
        $this->source->values = [];
        $this->read('2026-10-01', '2026-10-20');
        $left = $this->inSchool($this->school, function (): array {
            $this->assertSame(7, app(Stats::class)->recountRecent());

            return StatFreshDay::query()->orderBy('on_date')->pluck('on_date')->map(fn ($d): string => substr((string) $d, 0, 10))->all();
        });
        $this->assertSame('2026-10-13', end($left), '14 to 20 October are counted again.');
        $this->assertCount(13, $left);

        // The nightly command: counts again (nothing to forget now), then counts a year ahead, only for sources that are on.
        $this->source->calls = [];
        $this->artisan('stats:recount')->expectsOutputToContain('Counted again 0 day(s); counted ahead in 1 school(s).')->assertSuccessful();
        $this->assertSame([['2025-10-20', '2026-10-20']], $this->source->calls, 'A year up to yesterday, in one count.');
        $this->inSchool($this->school, function (): void {
            $this->assertSame(366, StatFreshDay::query()->where('source', 'fake')->count());
            $this->assertSame(366, StatFreshDay::query()->where('source', 'attendance')->count(), 'Real sources that are on, too.');
        });

        // Switched off for the school: not counted ahead.
        $this->inSchool($this->school, fn () => StatFreshDay::query()->delete());
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'fees', false);
        $this->source->calls = [];
        $this->artisan('stats:recount')->assertSuccessful();
        $this->assertSame([], $this->source->calls);
    }

    public function test_only_the_splits_asked_for(): void
    {
        $rows = [];

        foreach (['2026-10-20', '2026-10-21'] as $day) {
            foreach (['' => 9, 'class:1' => 5, 'class:12' => 4, 'section:3' => 5, 'classic' => 1] as $dim => $value) {
                $rows[] = ['on_date' => $day, 'dim' => $dim, 'metric' => 'count', 'value' => $value];
            }
        }

        $this->source->rows = $rows;
        $this->source->clip = true;
        $pick = fn (array $dims): array => array_map(fn (array $r): string => $r['on_date'].' '.$r['dim'],
            $this->inSchool($this->school, fn (): array => app(Stats::class)->daily('fake', '2026-10-20', '2026-10-21', $dims)));

        // Kept days (20th) and today (21st, live) alike.
        $this->assertSame(['2026-10-20 class:1', '2026-10-20 class:12', '2026-10-21 class:1', '2026-10-21 class:12'], $pick(['class:*']));
        $this->assertSame(['2026-10-20 ', '2026-10-20 section:3', '2026-10-21 ', '2026-10-21 section:3'], $pick(['', 'section:3']));
        $this->assertSame(['2026-10-20 class:1', '2026-10-21 class:1'], $pick(['class:1']));
        $this->assertSame([], $pick([]));
        $this->assertCount(10, $pick(['*']));

        foreach (['class:%*', 'a_b', 'x*y', 'Class:*'] as $bad) {
            try {
                $pick([$bad]);
                $this->fail("[$bad] should be refused.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_bad_ranges_are_refused(): void
    {
        foreach ([['2026-10-32', '2026-10-20'], ['2026-1-01', '2026-10-20'], ['2026-10-20', '2026-10-19'], ['2025-09-14', '2026-10-19'], ['x', 'y']] as [$from, $to]) {
            try {
                $this->read($from, $to);
                $this->fail("[$from, $to] should be refused.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        // 400 days is the most.
        $this->assertSame([], $this->read('2025-09-16', '2026-10-20'));
        $this->expectException(InvalidArgumentException::class);
        $this->inSchool($this->school, fn () => app(Stats::class)->daily('nope', '2026-10-19', '2026-10-19'));
    }

    public function test_a_source_giving_bad_rows_is_stopped(): void
    {
        $bad = [
            [['on_date' => '2026-10-18', 'dim' => '', 'metric' => 'count', 'value' => 1]],
            [['on_date' => '2026-10-19', 'dim' => '', 'metric' => '', 'value' => 1]],
            [['on_date' => '2026-10-19', 'dim' => str_repeat('x', 41), 'metric' => 'count', 'value' => 1]],
            [['on_date' => '2026-10-19', 'dim' => '', 'metric' => 'count', 'value' => 1], ['on_date' => '2026-10-19', 'dim' => '', 'metric' => 'count', 'value' => 2]],
        ];

        foreach ($bad as $rows) {
            $this->source->rows = $rows;

            try {
                $this->read('2026-10-19', '2026-10-19');
                $this->fail('Bad rows should be refused.');
            } catch (InvalidArgumentException) {
                $this->inSchool($this->school, fn () => $this->assertSame(0, StatFreshDay::query()->count(), 'Nothing is kept.'));
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $this->app->make(StatSources::class)->register(FakeSource::class);
    }
}

/** A stat source for the tests: one number a day, or rows given as they are. */
final class FakeSource implements StatSource
{
    /** @var array<string, int> */
    public array $values = [];

    /** @var list<array{on_date: string, dim: string, metric: string, value: int}>|null */
    public ?array $rows = null;

    /** @var list<array{0: string, 1: string}> */
    public array $calls = [];

    /** Give only the rows inside the range asked for. */
    public bool $clip = false;

    public function key(): string
    {
        return 'fake';
    }

    public function feature(): string
    {
        return 'fees';
    }

    public function compute(string $from, string $to): iterable
    {
        $this->calls[] = [$from, $to];

        if ($this->rows !== null) {
            return $this->clip ? array_values(array_filter($this->rows, fn (array $r): bool => $r['on_date'] >= $from && $r['on_date'] <= $to)) : $this->rows;
        }

        $rows = [];

        foreach ($this->values as $day => $value) {
            if ($day >= $from && $day <= $to) {
                $rows[] = ['on_date' => $day, 'dim' => '', 'metric' => 'count', 'value' => $value];
            }
        }

        $rows[] = ['on_date' => $from, 'dim' => 'zero', 'metric' => 'count', 'value' => 0];

        return $rows;
    }

    public function watches(): array
    {
        return [];
    }
}
