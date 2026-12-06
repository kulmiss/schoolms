<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PlatformChartsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role): User
    {
        return User::factory()->create(['platform_role' => $role, 'two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function widgets(string $role): array
    {
        $body = $this->actingAs($this->staff($role))->fromApp()->getJson('/api/v1/platform/overview/charts')->assertOk()->json();

        return collect($body['widgets'])->keyBy('key')->all();
    }

    public function test_schools_money_and_health_for_the_last_12_months(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'UTC'));
        $pro = Plan::query()->where('key', 'pro')->value('id');
        $this->makeSchool(['country' => 'KE', 'created_at' => '2026-12-01 08:00:00', 'plan_id' => $pro, 'plan_ends_on' => '2026-12-20']);
        $this->makeSchool(['country' => 'KE', 'created_at' => '2026-01-15 08:00:00']);
        $this->makeSchool(['country' => 'ET', 'created_at' => '2025-12-31 23:00:00']);
        $this->makeSchool(['country' => 'US', 'is_demo' => true]);
        // Closed: still a new school of its month, but not in the countries chart.
        $this->makeSchool(['country' => 'NG', 'status' => School::STATUS_CLOSED]);
        $paidSchool = $this->makeSchool(['country' => 'KE', 'created_at' => '2026-06-01 00:00:00']);

        $this->context()->runAs($paidSchool, function (): void {
            PlatformInvoice::factory()->create(['status' => 'paid', 'paid_on' => '2026-11-03', 'total' => 6900]);
            PlatformInvoice::factory()->create(['status' => 'paid', 'paid_on' => '2026-11-30', 'total' => 2500]);
            PlatformInvoice::factory()->create(['status' => 'paid', 'paid_on' => '2025-12-31', 'total' => 9900]);
            PlatformInvoice::factory()->create(['status' => 'unpaid', 'total' => 1000]);
        });

        $w = $this->widgets('owner');

        $this->assertSame('2026-01', $w['platform.new_schools']['labels'][0]);
        $this->assertSame('2026-12', $w['platform.new_schools']['labels'][11]);
        // Jan 2026 and Jun 2026 and Dec 2026 (the closed school counts as new too); 31 Dec 2025 is older; demo never.
        $new = $w['platform.new_schools']['series'][0]['values'];
        $this->assertSame([1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 2], $new);

        $this->assertSame(9400, $w['platform.money']['series'][0]['values'][10]);
        $this->assertSame(0, $w['platform.money']['series'][0]['values'][0]);

        $this->assertSame(['KE', 'ET'], $w['platform.countries']['labels']);
        $this->assertSame([3, 1], $w['platform.countries']['series'][0]['values']);

        $health = collect($w['platform.health']['items'])->keyBy('label');
        $this->assertSame(1, $health['admin.charts.expiring']['value']);
    }

    public function test_helpers_without_billing_see_no_money(): void
    {
        $this->assertArrayNotHasKey('platform.money', $this->widgets('support'));
        $this->assertArrayHasKey('platform.money', $this->widgets('billing'));
    }
}
