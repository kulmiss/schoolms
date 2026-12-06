<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Plan;
use App\Modules\ModuleRegistry;
use App\Platform\PlatformAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Super Admin: turn every module and feature ON or OFF for all schools or per plan.
 * (Per school: see SchoolController::setFeature.)
 */
final class FeatureController extends PlatformController
{
    public function index(ModuleRegistry $modules): JsonResponse
    {
        $plans = Plan::query()->orderBy('sort')->get(['id', 'key', 'name']);
        $rows = DB::table('feature_switches')->whereIn('scope', [SwitchScope::Global->value, SwitchScope::Plan->value])->get();

        $global = [];
        $byPlan = [];
        $planKeys = $plans->pluck('key', 'id')->all();

        foreach ($rows as $row) {
            if ($row->scope === SwitchScope::Global->value) {
                $global[$row->key] = (bool) $row->enabled;
            } elseif (isset($planKeys[$row->scope_id])) {
                $byPlan[$planKeys[$row->scope_id]][$row->key] = (bool) $row->enabled;
            }
        }

        $items = [];

        foreach ($modules->all() as $module) {
            $items[] = ['key' => $module->key, 'module' => $module->name, 'is_feature' => false, 'core' => $module->core, 'default_plans' => $module->defaultPlans];

            foreach ($module->features as $feature => $defaultPlans) {
                $items[] = ['key' => $module->featureKey($feature), 'module' => $module->name, 'is_feature' => true, 'core' => false, 'default_plans' => $defaultPlans];
            }
        }

        return response()->json([
            'plans' => $plans->map(fn (Plan $p): array => ['key' => $p->key, 'name' => $p->name])->values(),
            'items' => array_map(fn (array $item): array => $item + [
                'global' => $global[$item['key']] ?? null,
                'plans' => array_map(fn (string $plan): ?bool => $byPlan[$plan][$item['key']] ?? null, array_combine($plans->pluck('key')->all(), $plans->pluck('key')->all())),
            ], $items),
        ]);
    }

    public function update(Request $request, Features $features, ModuleRegistry $modules, PlatformAudit $audit): JsonResponse
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in([SwitchScope::Global->value, SwitchScope::Plan->value])],
            'plan' => ['required_if:scope,plan', 'nullable', 'string', Rule::exists('plans', 'key')],
            'key' => ['required', 'string', 'max:80'],
            'enabled' => ['present', 'nullable', 'boolean'],
        ]);

        $key = (string) $data['key'];
        [$module, $feature] = array_pad(explode('.', $key, 2), 2, null);

        if ($module === null || ! $modules->has($module) || ($feature !== null && ! array_key_exists($feature, $modules->get($module)->features))) {
            abort(422, __('Unknown module or feature.'));
        }

        if ($feature === null && $modules->get($module)->core) {
            abort(422, __('Core modules are always on.'));
        }

        $scope = SwitchScope::from($data['scope']);
        $scopeId = $scope === SwitchScope::Plan ? (int) Plan::query()->where('key', $data['plan'])->value('id') : 0;

        DB::transaction(function () use ($features, $scope, $scopeId, $key, $data, $audit): void {
            $old = DB::table('feature_switches')->where('scope', $scope->value)->where('scope_id', $scopeId)->where('key', $key)->value('enabled');

            if ($data['enabled'] === null) {
                $features->reset($scope, $scopeId, $key);
            } else {
                $features->set($scope, $scopeId, $key, (bool) $data['enabled']);
            }

            $audit->record('feature.switched', null, ['type' => 'feature', 'id' => $key, 'label' => $key], [
                'scope' => ['new' => $scope === SwitchScope::Plan ? 'plan:'.$data['plan'] : 'global'],
                'enabled' => ['old' => $old === null ? null : (bool) $old, 'new' => $data['enabled']],
            ]);
        });

        return response()->json(['ok' => true]);
    }
}
