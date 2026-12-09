<?php

declare(strict_types=1);

namespace Tests\Feature\Modules;

use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\Plan;
use App\Models\School;
use App\Modules\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class FeatureSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(ModuleRegistry::class, new ModuleRegistry([base_path('tests/Fixtures/modules')]));
        $this->app->forgetScopedInstances();
    }

    private function features(): Features
    {
        return $this->app->make(Features::class);
    }

    private function onPlan(string $key): School
    {
        return $this->makeSchool(['plan_id' => Plan::query()->where('key', $key)->value('id')]);
    }

    private function planId(string $key): int
    {
        return (int) Plan::query()->where('key', $key)->value('id');
    }

    public function test_defaults_follow_the_module_plans(): void
    {
        [$free, $basic, $pro] = [$this->onPlan('free'), $this->onPlan('basic'), $this->onPlan('pro')];

        $this->assertTrue($this->features()->enabled('alpha', $free));
        $this->assertFalse($this->features()->enabled('beta', $free));
        $this->assertTrue($this->features()->enabled('beta', $basic));
        $this->assertFalse($this->features()->enabled('alpha.reports', $basic));
        $this->assertTrue($this->features()->enabled('alpha.reports', $pro));
    }

    public function test_a_school_without_a_plan_is_treated_as_free(): void
    {
        $school = $this->makeSchool(['plan_id' => null]);

        $this->assertTrue($this->features()->enabled('alpha', $school));
        $this->assertFalse($this->features()->enabled('beta', $school));
    }

    /**
     * @return iterable<string, array{SwitchScope}>
     */
    public static function levels(): iterable
    {
        foreach (SwitchScope::cases() as $scope) {
            yield $scope->value => [$scope];
        }
    }

    #[DataProvider('levels')]
    public function test_any_level_off_turns_it_off(SwitchScope $scope): void
    {
        $school = $this->onPlan('pro');
        $id = match ($scope) {
            SwitchScope::Global => 0,
            SwitchScope::Plan => $this->planId('pro'),
            SwitchScope::School, SwitchScope::SchoolPreference => $school->id,
        };

        $this->features()->set($scope, $id, 'alpha', false);

        $this->assertFalse($this->features()->enabled('alpha', $school));
        $this->assertFalse($this->features()->enabled('alpha.reports', $school), 'A feature is off when its module is off.');
        $this->assertFalse($this->features()->enabled('beta', $school), 'A module is off when a module it needs is off.');

        $this->features()->reset($scope, $id, 'alpha');

        $this->assertTrue($this->features()->enabled('alpha', $school));
    }

    public function test_the_platform_can_turn_on_a_module_for_one_plan_or_one_school(): void
    {
        $free = $this->onPlan('free');
        $otherFree = $this->onPlan('free');

        $this->features()->set(SwitchScope::Plan, $this->planId('free'), 'alpha.reports', true);
        $this->assertTrue($this->features()->enabled('alpha.reports', $free));
        $this->assertTrue($this->features()->enabled('alpha.reports', $otherFree));

        $this->features()->set(SwitchScope::School, $otherFree->id, 'alpha.reports', false);
        $this->assertTrue($this->features()->enabled('alpha.reports', $free));
        $this->assertFalse($this->features()->enabled('alpha.reports', $otherFree));
    }

    public function test_the_school_owner_cannot_turn_on_what_the_plan_does_not_include(): void
    {
        $free = $this->onPlan('free');

        $this->features()->set(SwitchScope::SchoolPreference, $free->id, 'beta', true);

        $this->assertFalse($this->features()->enabled('beta', $free));
    }

    public function test_one_school_switch_does_not_touch_another_school(): void
    {
        [$a, $b] = [$this->onPlan('pro'), $this->onPlan('pro')];

        $this->features()->set(SwitchScope::School, $a->id, 'alpha', false);

        $this->assertFalse($this->features()->enabled('alpha', $a));
        $this->assertTrue($this->features()->enabled('alpha', $b));
    }

    public function test_changes_are_seen_by_a_fresh_request(): void
    {
        $school = $this->onPlan('pro');
        $this->assertTrue($this->features()->enabled('alpha', $school));

        $this->features()->set(SwitchScope::Global, 0, 'alpha', false);
        $this->app->forgetScopedInstances();

        $this->assertFalse($this->features()->enabled('alpha', $school));
    }

    public function test_unknown_keys_are_off_and_cannot_be_switched(): void
    {
        $school = $this->onPlan('pro');

        $this->assertFalse($this->features()->enabled('ghost', $school));
        $this->assertFalse($this->features()->enabled('alpha.ghost', $school));
        $this->expectException(InvalidArgumentException::class);
        $this->features()->set(SwitchScope::Global, 0, 'ghost', true);
    }

    public function test_global_switches_must_use_id_zero(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->features()->set(SwitchScope::Global, 5, 'alpha', true);
    }

    public function test_enabled_modules_lists_only_on_modules(): void
    {
        $keys = array_map(fn ($m) => $m->key, $this->features()->enabledModules($this->onPlan('free')));

        // Beta needs Basic; Gamma is a core module, so always on.
        $this->assertSame(['alpha', 'gamma'], $keys);
    }

    public function test_route_middleware_blocks_off_features(): void
    {
        Route::middleware(['api', 'school', 'feature:alpha.reports'])->get('/api/_test/reports', fn () => ['ok' => true]);
        [$free, $pro] = [$this->onPlan('free'), $this->onPlan('pro')];

        $this->actingAs($this->memberOf($pro))->getJson('/api/_test/reports')->assertOk();
        $this->actingAs($this->memberOf($free))->getJson('/api/_test/reports')->assertForbidden();
    }

    public function test_route_middleware_needs_a_school(): void
    {
        Route::middleware(['api', 'school', 'feature:alpha'])->get('/api/_test/alpha', fn () => ['ok' => true]);

        $this->getJson('/api/_test/alpha')->assertForbidden();
    }
}
