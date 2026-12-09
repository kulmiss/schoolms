<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Models\Plan;
use App\Models\School;
use App\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Super Admin: plans, their limits and their monthly prices per price region (US cents).
 */
final class PlanController extends PlatformController
{
    private const LIMITS = ['max_students', 'max_branches', 'max_staff', 'storage_mb'];

    public function index(): JsonResponse
    {
        $counts = School::query()->where('is_demo', false)->selectRaw('plan_id, count(*) as total')
            ->groupBy('plan_id')->pluck('total', 'plan_id')->all();

        return response()->json([
            'data' => Plan::query()->orderBy('sort')->get()->map(fn (Plan $plan): array => $this->present($plan) + [
                'schools' => (int) ($counts[$plan->id] ?? 0),
            ])->values(),
        ]);
    }

    public function update(Request $request, Plan $plan, PlatformAudit $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:60'],
            'max_students' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'max_branches' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            'max_staff' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'storage_mb' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'is_active' => ['sometimes', 'boolean'],
            // Monthly prices in US cents; null = not for sale in that region / no extra packs.
            'price_a' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'price_b' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'price_c' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'pack_a' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'pack_b' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
            'pack_c' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000000'],
        ]);

        if ($plan->key === Plan::FREE && collect(Plan::PRICES)->contains(fn (string $f): bool => ($data[$f] ?? null) !== null)) {
            abort(422, __('The Free plan has no price.'));
        }

        if (($data['is_active'] ?? true) === false && $plan->key === Plan::FREE) {
            abort(422, __('The Free plan cannot be turned off: new schools start on it.'));
        }

        DB::transaction(function () use ($plan, $data, $audit): void {
            $changes = [];

            foreach ($data as $field => $value) {
                if ($plan->getAttribute($field) !== $value) {
                    $changes[$field] = ['old' => $plan->getAttribute($field), 'new' => $value];
                }
            }

            if ($changes === []) {
                return;
            }

            $plan->fill($data)->save();
            $audit->record('plan.changed', null, ['type' => 'plan', 'id' => $plan->key, 'label' => $plan->name], $changes);
        });

        return response()->json($this->present($plan->refresh()));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Plan $plan): array
    {
        $out = ['key' => $plan->key, 'name' => $plan->name, 'is_active' => $plan->is_active];

        foreach ([...self::LIMITS, ...Plan::PRICES] as $field) {
            $out[$field] = $plan->getAttribute($field);
        }

        return $out;
    }
}
