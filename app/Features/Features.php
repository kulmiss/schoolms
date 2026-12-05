<?php

declare(strict_types=1);

namespace App\Features;

use App\Models\Plan;
use App\Models\School;
use App\Modules\ModuleDefinition;
use App\Modules\ModuleRegistry;
use Illuminate\Contracts\Cache\Repository as Cache;
use InvalidArgumentException;

/**
 * Answers "is this module / feature ON for this school?".
 *
 * ON only when EVERY level is ON: global, plan, school (platform), school preference (owner),
 * and every module it depends on. A level with no row uses its default:
 * global ON, plan ON if the plan is in the module's default_plans, school ON, preference ON.
 */
final class Features
{
    private const CACHE_KEY = 'features.switches.v1';

    /** @var array<string, array<int, array<string, bool>>>|null */
    private ?array $switches = null;

    /** @var array<int, string>|null plan id => plan key */
    private ?array $plans = null;

    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly Cache $cache,
    ) {}

    /**
     * @param  string  $key  "module" or "module.feature"
     */
    public function enabled(string $key, School $school): bool
    {
        [$moduleKey, $featureKey] = array_pad(explode('.', $key, 2), 2, null);

        if ($moduleKey === null || ! $this->registry->has($moduleKey)) {
            return false;
        }

        if (! $this->moduleEnabled($this->registry->get($moduleKey), $school)) {
            return false;
        }

        if ($featureKey === null) {
            return true;
        }

        $module = $this->registry->get($moduleKey);

        if (! array_key_exists($featureKey, $module->features)) {
            return false;
        }

        return $this->allLevelsOn($key, $module->features[$featureKey], $school);
    }

    /**
     * @return list<ModuleDefinition>
     */
    public function enabledModules(School $school): array
    {
        return array_values(array_filter(
            $this->registry->all(),
            fn (ModuleDefinition $module): bool => $this->moduleEnabled($module, $school),
        ));
    }

    /**
     * Turn something ON or OFF at one level.
     */
    public function set(SwitchScope $scope, int $scopeId, string $key, bool $enabled): void
    {
        $this->assertKnown($key);
        $this->assertScopeId($scope, $scopeId);

        if (! str_contains($key, '.') && $this->registry->get($key)->core) {
            throw new InvalidArgumentException("[$key] is a core module: it is always on.");
        }

        FeatureSwitch::query()->updateOrCreate(
            ['scope' => $scope, 'scope_id' => $scopeId, 'key' => $key],
            ['enabled' => $enabled],
        );

        $this->flush();
    }

    /**
     * Remove the row, so the level goes back to its default.
     */
    public function reset(SwitchScope $scope, int $scopeId, string $key): void
    {
        FeatureSwitch::query()
            ->where('scope', $scope)
            ->where('scope_id', $scopeId)
            ->where('key', $key)
            ->delete();

        $this->flush();
    }

    public function flush(): void
    {
        $this->cache->forget(self::CACHE_KEY);
        $this->switches = null;
        $this->plans = null;
    }

    /**
     * @param  list<string>  $trail
     */
    private function moduleEnabled(ModuleDefinition $module, School $school, array $trail = []): bool
    {
        // Core modules (students, classes, ...) cannot be switched off: the app needs them.
        if ($module->core) {
            return true;
        }

        foreach ($module->dependsOn as $dependency) {
            if (in_array($dependency, $trail, true)) {
                return false;
            }

            if (! $this->moduleEnabled($this->registry->get($dependency), $school, [...$trail, $module->key])) {
                return false;
            }
        }

        return $this->allLevelsOn($module->key, $module->defaultPlans, $school);
    }

    /**
     * @param  list<string>  $defaultPlans
     */
    private function allLevelsOn(string $key, array $defaultPlans, School $school): bool
    {
        $planId = $school->plan_id;
        $planKey = $planId === null ? Plan::FREE : ($this->plans()[$planId] ?? null);

        $levels = [
            $this->switch(SwitchScope::Global, 0, $key) ?? true,
            ($planId === null ? null : $this->switch(SwitchScope::Plan, $planId, $key))
                ?? ($planKey !== null && in_array($planKey, $defaultPlans, true)),
            $this->switch(SwitchScope::School, $school->id, $key) ?? true,
            $this->switch(SwitchScope::SchoolPreference, $school->id, $key) ?? true,
        ];

        return ! in_array(false, $levels, true);
    }

    private function switch(SwitchScope $scope, int $scopeId, string $key): ?bool
    {
        return $this->switches()[$scope->value][$scopeId][$key] ?? null;
    }

    /**
     * @return array<string, array<int, array<string, bool>>>
     */
    private function switches(): array
    {
        return $this->switches ??= $this->cache->rememberForever(self::CACHE_KEY, function (): array {
            $map = [];

            foreach (FeatureSwitch::query()->get() as $row) {
                $map[$row->scope->value][$row->scope_id][$row->key] = $row->enabled;
            }

            return $map;
        });
    }

    /**
     * @return array<int, string>
     */
    private function plans(): array
    {
        if ($this->plans === null) {
            $this->plans = [];

            foreach (Plan::query()->get(['id', 'key']) as $plan) {
                $this->plans[$plan->id] = $plan->key;
            }
        }

        return $this->plans;
    }

    private function assertKnown(string $key): void
    {
        [$moduleKey, $featureKey] = array_pad(explode('.', $key, 2), 2, null);

        if ($moduleKey === null || ! $this->registry->has($moduleKey)) {
            throw new InvalidArgumentException("Unknown module [$key].");
        }

        if ($featureKey !== null && ! array_key_exists($featureKey, $this->registry->get($moduleKey)->features)) {
            throw new InvalidArgumentException("Unknown feature [$key].");
        }
    }

    private function assertScopeId(SwitchScope $scope, int $scopeId): void
    {
        if (($scope === SwitchScope::Global) !== ($scopeId === 0)) {
            throw new InvalidArgumentException('Global switches use id 0; other switches need a plan or school id.');
        }
    }
}
