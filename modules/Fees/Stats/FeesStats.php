<?php

declare(strict_types=1);

namespace Modules\Fees\Stats;

use App\Stats\StatSource;
use Illuminate\Database\Eloquent\Model;
use Modules\Fees\Models\Payment;
use Modules\Fees\Models\Refund;

/**
 * Money per day, for dashboards, in cents: fees received (receipts not void, by the day paid, also per method)
 * and money given back (paid refunds, by the day paid out). Same rules as the income vs expenses report (D117).
 */
final class FeesStats implements StatSource
{
    public const KEY = 'fees';

    public function key(): string
    {
        return self::KEY;
    }

    public function feature(): string
    {
        return 'fees';
    }

    public function compute(string $from, string $to): iterable
    {
        $day = 'substr(cast(paid_on as char(10)), 1, 10)';
        $received = Payment::query()->whereNull('voided_at')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)
            ->selectRaw("$day as d, method, sum(amount) as total, count(*) as n")->groupBy('d', 'method')->orderBy('d')->orderBy('method')->toBase()->get();
        $totals = [];

        foreach ($received as $row) {
            $d = (string) $row->d;
            $totals[$d]['received'] = ($totals[$d]['received'] ?? 0) + (int) $row->total;
            $totals[$d]['receipts'] = ($totals[$d]['receipts'] ?? 0) + (int) $row->n;

            yield ['on_date' => $d, 'dim' => 'method:'.$row->method, 'metric' => 'received', 'value' => (int) $row->total];
        }

        $givenBack = Refund::query()->where('status', 'paid')->whereDate('paid_on', '>=', $from)->whereDate('paid_on', '<=', $to)
            ->selectRaw("$day as d, sum(amount) as total")->groupBy('d')->toBase()->pluck('total', 'd');

        foreach ($givenBack as $d => $total) {
            $totals[(string) $d]['given_back'] = (int) $total;
        }

        ksort($totals);

        foreach ($totals as $d => $metrics) {
            foreach ($metrics as $metric => $value) {
                yield ['on_date' => (string) $d, 'dim' => '', 'metric' => $metric, 'value' => $value];
            }
        }
    }

    public function watches(): array
    {
        $days = fn (Model $m): array => [$m->getOriginal('paid_on'), $m->getAttribute('paid_on')];

        return [Payment::class => $days, Refund::class => $days];
    }
}
