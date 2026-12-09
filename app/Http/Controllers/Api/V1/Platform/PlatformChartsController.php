<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Models\ClosureRequest;
use App\Models\FeedbackReport;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\UpgradeRequest;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Charts for the Super Admin dashboard (brief): schools (new, country, plan), money (paid,
 * expiring, unpaid), use and health. Same widget shape as the school dashboards. Demo schools
 * are left out. Money only for staff who may see billing.
 */
final class PlatformChartsController extends PlatformController
{
    private const MONTHS = 12;

    public function __construct(private readonly CurrentSchool $context) {}

    public function __invoke(Request $request): JsonResponse
    {
        $role = $this->role($request);
        $months = $this->months();

        $widgets = [
            $this->newSchools($months),
            $this->countries(),
            $this->plans(),
            $this->health(),
        ];

        if ($role->can('billing.manage')) {
            array_splice($widgets, 1, 0, [$this->money($months)]);
        }

        return response()->json(['currency' => 'USD', 'widgets' => $widgets]);
    }

    /**
     * @return list<string> the last 12 months, oldest first ("2026-01")
     */
    private function months(): array
    {
        $start = CarbonImmutable::now('UTC')->startOfMonth()->subMonths(self::MONTHS - 1);

        return array_map(fn (int $i): string => $start->addMonths($i)->format('Y-m'), range(0, self::MONTHS - 1));
    }

    /**
     * @param  list<string>  $months
     * @return array<string, mixed>
     */
    private function newSchools(array $months): array
    {
        $counts = array_fill_keys($months, 0);
        $since = CarbonImmutable::parse($months[0].'-01', 'UTC');

        School::query()->where('is_demo', false)->where('created_at', '>=', $since)->pluck('created_at')
            ->each(function (mixed $at) use (&$counts): void {
                $key = CarbonImmutable::parse($at)->utc()->format('Y-m');

                if (isset($counts[$key])) {
                    $counts[$key]++;
                }
            });

        return ['key' => 'platform.new_schools', 'kind' => 'bar', 'title' => 'admin.charts.newSchools', 'unit' => 'count', 'label_type' => 'month',
            'labels' => $months, 'series' => [['key' => 'new', 'label' => 'admin.charts.schools', 'values' => array_values($counts)]]];
    }

    /**
     * @param  list<string>  $months
     * @return array<string, mixed>
     */
    private function money(array $months): array
    {
        $paid = array_fill_keys($months, 0);
        $since = CarbonImmutable::parse($months[0].'-01', 'UTC');

        $invoices = $this->context->bypass(fn () => PlatformInvoice::query()->where('status', PlatformInvoice::PAID)
            ->where('paid_on', '>=', $since->toDateString())->get(['paid_on', 'total']));

        foreach ($invoices as $invoice) {
            $key = $invoice->paid_on?->format('Y-m');

            if ($key !== null && isset($paid[$key])) {
                $paid[$key] += $invoice->total;
            }
        }

        return ['key' => 'platform.money', 'kind' => 'bar', 'title' => 'admin.charts.money', 'unit' => 'money', 'label_type' => 'month',
            'labels' => $months, 'series' => [['key' => 'paid', 'label' => 'admin.charts.paid', 'values' => array_values($paid)]]];
    }

    /**
     * @return array<string, mixed>
     */
    private function countries(): array
    {
        $rows = DB::table('schools')->whereNull('deleted_at')->where('is_demo', false)->where('status', '!=', School::STATUS_CLOSED)
            ->selectRaw('country, count(*) as total')->groupBy('country')->orderByDesc('total')->orderBy('country')->get();
        // The 9 biggest countries, then everything else together.
        $labels = [];
        $values = [];
        $rest = 0;

        foreach ($rows as $i => $row) {
            if ($i < 9) {
                $labels[] = is_string($row->country) && $row->country !== '' ? $row->country : '—';
                $values[] = (int) $row->total;
            } else {
                $rest += (int) $row->total;
            }
        }

        if ($rest > 0) {
            $labels[] = (string) __('Other countries');
            $values[] = $rest;
        }

        return ['key' => 'platform.countries', 'kind' => 'bar', 'title' => 'admin.charts.countries', 'unit' => 'count', 'label_type' => 'text',
            'labels' => $labels, 'series' => [['key' => 'schools', 'label' => 'admin.charts.schools', 'values' => $values]]];
    }

    /**
     * @return array<string, mixed>
     */
    private function plans(): array
    {
        $plans = Plan::query()->orderBy('sort')->get(['id', 'name']);
        $counts = School::query()->where('is_demo', false)->where('status', '!=', School::STATUS_CLOSED)
            ->selectRaw('plan_id, count(*) as total')->groupBy('plan_id')->pluck('total', 'plan_id');

        return ['key' => 'platform.plans', 'kind' => 'bar', 'title' => 'admin.charts.plans', 'unit' => 'count', 'label_type' => 'text',
            'labels' => $plans->pluck('name')->values()->all(),
            'series' => [['key' => 'schools', 'label' => 'admin.charts.schools', 'values' => $plans->map(fn (Plan $p): int => (int) ($counts[$p->id] ?? 0))->values()->all()]]];
    }

    /**
     * @return array<string, mixed>
     */
    private function health(): array
    {
        $real = School::query()->where('is_demo', false)->select('id');
        $active = $this->context->bypass(fn (): int => User::query()->where('last_login_at', '>=', now()->subDays(30))
            ->whereIn('id', Membership::query()->whereIn('school_id', $real)->where('status', Membership::STATUS_ACTIVE)->select('user_id'))->count());
        [$feedback, $upgrades, $closures] = $this->context->bypass(fn (): array => [
            FeedbackReport::query()->where('status', 'new')->count(),
            UpgradeRequest::query()->where('status', UpgradeRequest::OPEN)->count(),
            ClosureRequest::query()->where('status', ClosureRequest::OPEN)->count(),
        ]);
        $expiring = School::query()->where('is_demo', false)->whereNotNull('plan_ends_on')
            ->whereBetween('plan_ends_on', [now()->toDateString(), now()->addDays(30)->toDateString()])->count();
        $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDays(7))->count();
        $waiting = DB::table('jobs')->count();

        return ['key' => 'platform.health', 'kind' => 'stats', 'title' => 'admin.charts.health', 'items' => [
            ['label' => 'admin.charts.activePeople', 'value' => $active, 'unit' => 'count'],
            ['label' => 'admin.charts.expiring', 'value' => $expiring, 'unit' => 'count', 'tone' => $expiring > 0 ? 'warn' : 'good'],
            ['label' => 'admin.charts.feedback', 'value' => $feedback, 'unit' => 'count', 'tone' => $feedback > 0 ? 'warn' : 'good', 'link' => '/admin/feedback'],
            ['label' => 'admin.charts.requests', 'value' => $upgrades + $closures, 'unit' => 'count', 'tone' => $upgrades + $closures > 0 ? 'warn' : 'good'],
            ['label' => 'admin.charts.failedJobs', 'value' => $failed, 'unit' => 'count', 'tone' => $failed > 0 ? 'bad' : 'good'],
            ['label' => 'admin.charts.waitingJobs', 'value' => $waiting, 'unit' => 'count'],
        ]];
    }
}
