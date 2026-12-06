<?php

declare(strict_types=1);

namespace Modules\Finance\Http\Controllers;

use App\Access\Access;
use App\Files\PrivateFiles;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Money\Money;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Finance\FinanceReport;
use Modules\Finance\Ledger;
use Modules\Finance\Models\FinanceCategory;
use Modules\Finance\Models\FinanceEntry;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Expenses and other income (D114–D117), their categories, bills, and the income vs expenses report. */
final class FinanceController extends Controller
{
    private const PER_PAGE = 50;

    public function __construct(
        private readonly Ledger $ledger,
        private readonly FinanceReport $report,
        private readonly PrivateFiles $files,
        private readonly Access $access,
        private readonly CurrentSchool $context,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->ledger->ensureDefaults();
        $data = $request->validate(['kind' => ['nullable', Rule::in(FinanceCategory::KINDS)], 'category' => ['nullable', 'string', 'max:30'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']]);
        $page = (int) ($data['page'] ?? 1);
        $query = FinanceEntry::query()->with('category')
            ->when(isset($data['kind']), fn ($q) => $q->where('kind', $data['kind']))
            ->when(isset($data['category']), fn ($q) => $q->where('category_id', FinanceCategory::query()->withTrashed()
                ->where('ulid', $data['category'])->value('id') ?? abort(404)))
            ->when(isset($data['from']), fn ($q) => $q->whereDate('happened_on', '>=', $data['from']))
            ->when(isset($data['to']), fn ($q) => $q->whereDate('happened_on', '<=', $data['to']));
        $count = (clone $query)->count();
        $live = (clone $query)->whereNull('voided_at');
        $entries = $query->orderByDesc('happened_on')->orderByDesc('id')->forPage($page, self::PER_PAGE)->get();
        $money = $this->money();

        return response()->json([
            'currency' => $this->school()->currency,
            'today' => $this->today(),
            'categories' => FinanceCategory::query()->orderBy('kind')->orderBy('sort')->orderBy('name')->get()
                ->map(fn (FinanceCategory $c): array => ['id' => $c->ulid, 'kind' => $c->kind, 'name' => $c->name])->values()->all(),
            'count' => $count,
            'page' => $page,
            'per_page' => self::PER_PAGE,
            'totals' => ['income' => $money((int) (clone $live)->where('kind', 'income')->sum('amount')),
                'expense' => $money((int) (clone $live)->where('kind', 'expense')->sum('amount'))],
            'data' => $entries->map(fn (FinanceEntry $e): array => $this->present($e))->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->currentUser($request);
        $this->ledger->ensureDefaults();
        $data = $request->validate(['kind' => ['required', Rule::in(FinanceCategory::KINDS)], 'category' => ['required', 'string', 'max:30'],
            'amount' => ['required', 'string', 'max:20'], 'happened_on' => ['required', 'date_format:Y-m-d'],
            'method' => ['required', Rule::in(FinanceEntry::METHODS)], 'reference' => ['nullable', 'string', 'max:60'],
            'party' => ['nullable', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:255'], 'bill' => ['nullable', 'file']]);
        $category = FinanceCategory::query()->where('ulid', $data['category'])->first()
            ?? throw ValidationException::withMessages(['category' => __('Choose a category of this kind.')]);
        $amount = Money::parse((string) $data['amount'], $this->school()->currency)
            ?? throw ValidationException::withMessages(['amount' => __('Enter an amount above 0.')]);
        $bill = $request->file('bill');
        $text = fn (string $key): ?string => isset($data[$key]) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;

        $entry = $this->ledger->record(['kind' => (string) $data['kind'], 'category' => $category, 'amount' => $amount,
            'happened_on' => (string) $data['happened_on'], 'method' => (string) $data['method'], 'reference' => $text('reference'),
            'party' => $text('party'), 'note' => $text('note')], $bill instanceof UploadedFile ? $bill : null, $user, $this->access->membership($user)?->id);

        return response()->json($this->present($entry->load('category')), 201);
    }

    public function void(Request $request, FinanceEntry $entry): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->ledger->void($entry, trim((string) $data['reason']), $this->access->membership($this->currentUser($request))?->id);

        return response()->json($this->present($entry->refresh()->load('category')));
    }

    /** The bill, never by a public link (D116). */
    public function bill(FinanceEntry $entry): StreamedResponse
    {
        $file = $entry->file ?? abort(404);

        return $this->files->download($file, $file->original_name);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $this->ledger->ensureDefaults();
        $data = $request->validate(['kind' => ['required', Rule::in(FinanceCategory::KINDS)], 'name' => ['required', 'string', 'max:60']]);
        $name = trim((string) $data['name']);
        $this->uniqueName((string) $data['kind'], $name);
        $category = FinanceCategory::query()->create(['kind' => $data['kind'], 'name' => $name,
            'sort' => (int) FinanceCategory::query()->where('kind', $data['kind'])->max('sort') + 1]);

        return response()->json(['id' => $category->ulid, 'kind' => $category->kind, 'name' => $category->name], 201);
    }

    public function updateCategory(Request $request, FinanceCategory $category): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);
        $name = trim((string) $data['name']);
        $this->uniqueName($category->kind, $name, $category->id);
        $category->update(['name' => $name]);

        return response()->json(['id' => $category->ulid, 'kind' => $category->kind, 'name' => $category->name]);
    }

    /** To the recycle bin; entries keep it. */
    public function destroyCategory(FinanceCategory $category): JsonResponse
    {
        $category->delete();

        return response()->json(['ok' => true]);
    }

    public function report(Request $request): JsonResponse
    {
        [$from, $to] = $this->range($request);
        $report = $this->report->build($from, $to);
        $money = $this->money();
        $line = fn (array $l): array => ['months' => array_map($money, $l['months']), 'total' => $money($l['total'])];

        return response()->json([
            'from' => $from,
            'to' => $to,
            'months' => $report['months'],
            'sources' => array_map(fn (array $l): array => ['key' => $l['key'], 'label' => $l['label']] + $line($l), $report['sources']),
            'income' => array_map(fn (array $l): array => ['name' => $l['name']] + $line($l), $report['income']),
            'expenses' => array_map(fn (array $l): array => ['name' => $l['name']] + $line($l), $report['expenses']),
            'totals' => ['income' => array_map($money, $report['totals']['income']), 'expenses' => array_map($money, $report['totals']['expenses']),
                'net' => array_map($money, $report['totals']['net']), 'income_total' => $money($report['totals']['income_total']),
                'expenses_total' => $money($report['totals']['expenses_total']), 'net_total' => $money($report['totals']['net_total'])],
        ]);
    }

    public function reportCsv(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $report = $this->report->build($from, $to);
        $money = $this->money();

        return response()->streamDownload(function () use ($report, $money): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\u{FEFF}");
            $put = fn (array $cells) => fputcsv($out, $cells, escape: '');
            $put([__('Line'), ...$report['months'], __('Total')]);

            foreach ($report['sources'] as $l) {
                $put([self::safe($l['name']), ...array_map($money, $l['months']), $money($l['total'])]);
            }

            foreach ($report['income'] as $l) {
                $put([self::safe(__('Income').': '.$l['name']), ...array_map($money, $l['months']), $money($l['total'])]);
            }

            $put([__('All income'), ...array_map($money, $report['totals']['income']), $money($report['totals']['income_total'])]);

            foreach ($report['expenses'] as $l) {
                $put([self::safe(__('Expense').': '.$l['name']), ...array_map($money, $l['months']), $money($l['total'])]);
            }

            $put([__('All expenses'), ...array_map($money, $report['totals']['expenses']), $money($report['totals']['expenses_total'])]);
            $put([__('Left over'), ...array_map($money, $report['totals']['net']), $money($report['totals']['net_total'])]);
            fclose($out);
        }, "income-vs-expenses-$from-$to.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(FinanceEntry $e): array
    {
        return ['id' => $e->ulid, 'kind' => $e->kind, 'category' => ['id' => $e->category?->ulid, 'name' => $e->category->name ?? ''],
            'amount' => Money::toDecimal($e->amount, $this->school()->currency), 'happened_on' => $e->happened_on->toDateString(), 'method' => $e->method,
            'reference' => $e->reference, 'party' => $e->party, 'note' => $e->note, 'has_bill' => $e->stored_file_id !== null,
            'voided' => $e->voided_at === null ? null : ['at' => $e->voided_at->toIso8601String(), 'reason' => $e->void_reason]];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function range(Request $request): array
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $to = (string) ($data['to'] ?? $this->today());
        // Default: the last 12 months, from the first day of the month.
        $from = (string) ($data['from'] ?? Carbon::parse(substr($to, 0, 7).'-01')->subMonthsNoOverflow(11)->toDateString());

        if ($from > $to) {
            throw ValidationException::withMessages(['to' => __('The end must be on or after the start.')]);
        }

        if (count($this->report->months($from, $to)) > FinanceReport::MAX_MONTHS) {
            throw ValidationException::withMessages(['to' => __('Choose at most :months months.', ['months' => FinanceReport::MAX_MONTHS])]);
        }

        return [$from, $to];
    }

    private function uniqueName(string $kind, string $name, ?int $except = null): void
    {
        $taken = FinanceCategory::query()->where('kind', $kind)->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists();

        if ($taken) {
            throw ValidationException::withMessages(['name' => __('There is already a category with this name.')]);
        }
    }

    /**
     * @return \Closure(int): string
     */
    private function money(): \Closure
    {
        $currency = $this->school()->currency;

        return fn (int $minor): string => Money::toDecimal($minor, $currency);
    }

    private function today(): string
    {
        return Carbon::now($this->school()->timezone)->toDateString();
    }

    private function school(): School
    {
        return School::query()->findOrFail($this->context->idOrFail());
    }

    private static function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
