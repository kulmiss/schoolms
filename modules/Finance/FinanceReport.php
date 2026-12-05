<?php

declare(strict_types=1);

namespace Modules\Finance;

use App\Finance\IncomeSources;
use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Support\Carbon;
use Modules\Finance\Models\FinanceCategory;
use Modules\Finance\Models\FinanceEntry;

/**
 * Income vs expenses per month (D117): money from modules (e.g. fees), other income by category,
 * expenses by category, and what is left. Whole minor units; sums done by the database.
 */
final class FinanceReport
{
    /** The longest range at once. */
    public const MAX_MONTHS = 24;

    public function __construct(
        private readonly IncomeSources $sources,
        private readonly CurrentSchool $context,
    ) {}

    /**
     * @return array{months: list<string>, sources: list<array{key: string, label: string, name: string, months: list<int>, total: int}>,
     *     income: list<array{name: string, months: list<int>, total: int}>, expenses: list<array{name: string, months: list<int>, total: int}>,
     *     totals: array{income: list<int>, expenses: list<int>, net: list<int>, income_total: int, expenses_total: int, net_total: int}}
     */
    public function build(string $from, string $to): array
    {
        $school = School::query()->findOrFail($this->context->idOrFail());
        $months = $this->months($from, $to);
        $index = array_flip($months);
        $row = fn (array $byMonth): array => array_map(fn (string $m): int => (int) ($byMonth[$m] ?? 0), $months);

        $sources = [];

        foreach ($this->sources->for($school) as $source) {
            foreach ($source->lines($from, $to) as $line) {
                $values = $row($line['months']);
                $sources[] = ['key' => $line['key'], 'label' => $line['label'], 'name' => $line['name'], 'months' => $values, 'total' => array_sum($values)];
            }
        }

        $byCategory = function (string $kind) use ($from, $to, $row): array {
            $sums = FinanceEntry::query()->where('kind', $kind)->whereNull('voided_at')->whereDate('happened_on', '>=', $from)
                ->whereDate('happened_on', '<=', $to)
                ->selectRaw('category_id, substr(cast(happened_on as char(10)), 1, 7) as ym, sum(amount) as total')
                ->groupBy('category_id', 'ym')->get();
            $names = FinanceCategory::query()->withTrashed()->whereIn('id', $sums->pluck('category_id')->unique()->all())
                ->orderBy('sort')->orderBy('name')->pluck('name', 'id');
            $lines = [];

            foreach ($names as $id => $name) {
                $values = $row($sums->where('category_id', $id)->mapWithKeys(fn ($s): array => [(string) $s->getAttribute('ym') => (int) $s->getAttribute('total')])->all());
                $lines[] = ['name' => (string) $name, 'months' => $values, 'total' => array_sum($values)];
            }

            return $lines;
        };

        $income = $byCategory('income');
        $expenses = $byCategory('expense');
        $sum = fn (array $lines): array => array_map(fn (int $i): int => array_sum(array_map(fn (array $l): int => $l['months'][$i], $lines)), array_values($index));
        $incomeTotals = array_map(fn (int $a, int $b): int => $a + $b, $sum($sources), $sum($income));
        $expenseTotals = $sum($expenses);
        $net = array_map(fn (int $a, int $b): int => $a - $b, $incomeTotals, $expenseTotals);

        return ['months' => $months, 'sources' => $sources, 'income' => $income, 'expenses' => $expenses, 'totals' => [
            'income' => $incomeTotals, 'expenses' => $expenseTotals, 'net' => $net,
            'income_total' => array_sum($incomeTotals), 'expenses_total' => array_sum($expenseTotals), 'net_total' => array_sum($net)]];
    }

    /**
     * Every month touched by the range, "YYYY-MM".
     *
     * @return list<string>
     */
    public function months(string $from, string $to): array
    {
        $months = [];
        $cursor = Carbon::parse(substr($from, 0, 7).'-01');
        $last = substr($to, 0, 7);

        while ($cursor->format('Y-m') <= $last) {
            $months[] = $cursor->format('Y-m');
            $cursor = $cursor->addMonthNoOverflow();
        }

        return $months;
    }
}
