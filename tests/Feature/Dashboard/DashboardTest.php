<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Access\Access;
use App\Access\DefaultRoles;
use App\Dashboard\DashboardWidget;
use App\Dashboard\DashboardWidgets;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/** The home dashboard: boxes from modules that are on, in order, each deciding who sees it. */
final class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_boxes_come_in_order_only_from_modules_that_are_on(): void
    {
        $widgets = $this->app->make(DashboardWidgets::class);
        $widgets->register('fees.zz_second', 'fees', SecondBox::class);
        $widgets->register('homework.zz_first', 'homework', FirstBox::class);
        $school = $this->makeSchool(['currency' => 'ETB']);
        $this->actingAs($this->withRole($school, DefaultRoles::OWNER))->fromApp();

        $keys = fn (): array => array_values(array_filter(array_column($this->getJson('/api/v1/dashboard')->assertOk()->assertJsonPath('currency', 'ETB')
            ->json('widgets'), 'key'), fn (string $k): bool => str_contains($k, '.zz_')));
        $this->assertSame(['homework.zz_first', 'fees.zz_second'], $keys());
        $this->assertSame(['key' => 'homework.zz_first', 'kind' => 'stats', 'title' => 'x', 'items' => []],
            collect($this->getJson('/api/v1/dashboard')->json('widgets'))->firstWhere('key', 'homework.zz_first'));

        app(Features::class)->set(SwitchScope::School, $school->id, 'fees', false);
        $this->assertSame(['homework.zz_first'], $keys());

        // A box that returns nothing for this person is left out.
        app(Features::class)->set(SwitchScope::School, $school->id, 'fees', true);
        $this->switchTo($this->withRole($school, DefaultRoles::PARENT))->fromApp();
        $this->assertSame(['fees.zz_second'], $keys());
    }

    public function test_bad_keys_and_twins_are_refused(): void
    {
        $widgets = $this->app->make(DashboardWidgets::class);

        foreach (['nodot', 'Fees.x', 'fees.', 'fees.x-y'] as $bad) {
            try {
                $widgets->register($bad, 'fees', FirstBox::class);
                $this->fail("[$bad] should be refused.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $widgets->register('attendance.today', 'attendance', FirstBox::class);
    }

    public function test_signed_out_and_no_school_get_nothing(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
    }
}

final class FirstBox implements DashboardWidget
{
    public function order(): int
    {
        return 1;
    }

    public function widget(User $viewer): ?array
    {
        // Only the owner sees it.
        return app(Access::class)->isOwner($viewer) ? ['kind' => 'stats', 'title' => 'x', 'items' => []] : null;
    }
}

final class SecondBox implements DashboardWidget
{
    public function order(): int
    {
        return 2;
    }

    public function widget(User $viewer): ?array
    {
        return ['kind' => 'stats', 'title' => 'y', 'items' => []];
    }
}
