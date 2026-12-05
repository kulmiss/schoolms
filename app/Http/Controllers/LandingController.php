<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Billing\BillingPeriod;
use App\Billing\PriceRegions;
use App\Demo\LiveDemo;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Tenancy\CurrentSchool;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * "/" — the public landing page (brief §3) for visitors; the app for people who are signed in
 * and for the installed app (manifest start_url "/?source=pwa").
 */
final class LandingController extends Controller
{
    public function __invoke(Request $request, AppShellController $shell, PriceRegions $regions): View
    {
        // The live demo's own address opens the app (its sign-in page) straight away.
        if (Auth::guard('web')->check() || $request->query('source') === 'pwa' || LiveDemo::on()) {
            return $shell($request);
        }

        // Behind Cloudflare the visitor's country comes in this header (XX = unknown); an unknown
        // country is region C, and the visitor can switch (Q-landing-1).
        $country = strtoupper((string) $request->header('CF-IPCountry', ''));
        $region = preg_match('/^[A-Z]{2}$/', $country) === 1 ? $regions->of($country) : PriceRegions::DEFAULT;

        return view('landing.index', [
            'plans' => self::plans(),
            'region' => $region,
            'trust' => self::trust(),
            'demoUrl' => rtrim((string) config('schoolms.landing.demo_url'), '/'),
            'whatsapp' => (string) config('schoolms.support.whatsapp'),
            'supportEmail' => (string) config('schoolms.support.email'),
            'demoPassword' => DemoSeeder::PASSWORD,
        ]);
    }

    /**
     * Every active plan with its limits and, per region and period, its price in US cents.
     *
     * @return list<array{key: string, name: string, students: int|null, branches: int|null, staff: int|null, storage_gb: int|null, prices: array<string, array<string, int|null>>, packs: array<string, array<string, int|null>>}>
     */
    public static function plans(): array
    {
        return array_values(Plan::query()->where('is_active', true)->orderBy('sort')->get()->map(function (Plan $plan): array {
            $prices = [];
            $packs = [];

            foreach (PriceRegions::ALL as $r) {
                foreach (BillingPeriod::ALL as $period) {
                    $monthly = $plan->monthlyPrice($r);
                    $pack = $plan->packPrice($r);
                    $prices[$r][$period] = $monthly === null ? null : BillingPeriod::price($monthly, $period);
                    $packs[$r][$period] = $pack === null ? null : BillingPeriod::price($pack, $period);
                }
            }

            return [
                'key' => $plan->key,
                'name' => $plan->name,
                'students' => $plan->max_students,
                'branches' => $plan->max_branches,
                'staff' => $plan->max_staff,
                'storage_gb' => $plan->storage_mb === null ? null : intdiv($plan->storage_mb, 1024),
                'prices' => $prices,
                'packs' => $packs,
            ];
        })->all());
    }

    /**
     * Real numbers only (brief): open real schools and the people using them, or null while
     * there are fewer real schools than the set minimum. Counted once an hour.
     *
     * @return array{schools: int, people: int}|null
     */
    public static function trust(): ?array
    {
        $numbers = Cache::remember('landing.trust', 3600, function (): array {
            $schools = School::query()->where('is_demo', false)->where('status', School::STATUS_ACTIVE)->pluck('id');
            $people = app(CurrentSchool::class)->bypass(fn (): int => Membership::query()->whereIn('school_id', $schools)
                ->where('status', Membership::STATUS_ACTIVE)->distinct()->count('user_id'));

            return ['schools' => $schools->count(), 'people' => $people];
        });

        return $numbers['schools'] >= (int) config('schoolms.landing.trust_min_schools') ? $numbers : null;
    }
}
