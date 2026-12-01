<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;

/**
 * Numbers for the Super Admin dashboard. Demo schools are counted apart.
 */
final class OverviewController extends PlatformController
{
    public function __invoke(CurrentSchool $context): JsonResponse
    {
        $real = School::query()->where('is_demo', false);

        $byStatus = (clone $real)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')
            ->map(fn (mixed $n): int => (int) $n)->all();

        $byPlan = Plan::query()->orderBy('sort')->get(['id', 'key', 'name'])->map(fn (Plan $plan): array => [
            'key' => $plan->key,
            'name' => $plan->name,
            'schools' => (clone $real)->where('plan_id', $plan->id)->count(),
        ])->values();

        $people = $context->bypass(fn (): int => Membership::query()
            ->whereIn('school_id', (clone $real)->select('id'))
            ->where('status', Membership::STATUS_ACTIVE)
            ->count());

        return response()->json([
            'schools' => (clone $real)->count(),
            'new_schools_30_days' => (clone $real)->where('created_at', '>=', now()->subDays(30))->count(),
            'demo_schools' => School::query()->where('is_demo', true)->count(),
            'by_status' => [
                School::STATUS_ACTIVE => $byStatus[School::STATUS_ACTIVE] ?? 0,
                School::STATUS_READ_ONLY => $byStatus[School::STATUS_READ_ONLY] ?? 0,
                School::STATUS_SUSPENDED => $byStatus[School::STATUS_SUSPENDED] ?? 0,
                School::STATUS_CLOSED => $byStatus[School::STATUS_CLOSED] ?? 0,
            ],
            'by_plan' => $byPlan,
            'active_people' => $people,
        ]);
    }
}
