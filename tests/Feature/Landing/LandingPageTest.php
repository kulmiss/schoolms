<?php

declare(strict_types=1);

namespace Tests\Feature\Landing;

use App\Http\Controllers\LandingController;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\School;
use App\Models\User;
use App\Tenancy\CurrentSchool;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_visitors_see_the_landing_page(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Run your school', false)
            ->assertSee('<link rel="canonical"', false)
            ->assertSee('application/ld+json', false)
            ->assertSee('href="/sign-up"', false)
            ->assertDontSee('<div id="app"></div>', false);
    }

    public function test_signed_in_people_and_the_installed_app_get_the_app(): void
    {
        $this->get('/?source=pwa')->assertOk()->assertSee('<div id="app"></div>', false);

        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertOk()
            ->assertSee('<div id="app"></div>', false)
            ->assertDontSee('Run your school', false);
    }

    public function test_the_installed_app_starts_on_the_app_not_the_landing_page(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);

        $this->assertSame('/?source=pwa', $manifest['start_url']);
    }

    public function test_prices_follow_the_visitor_region_and_every_period_is_on_the_page(): void
    {
        // Pro in region A: $249 a month, per term 4 × 249 − 5% = $946.20, yearly 10 × = $2,490.
        $this->withHeader('CF-IPCountry', 'US')->get('/')
            ->assertSee('data-region="A"', false)
            ->assertSee('<span class="text-4xl font-extrabold" data-price>$249</span>', false)
            ->assertSee('&quot;term&quot;:94620', false)
            ->assertSee('&quot;yearly&quot;:249000', false);

        // Brazil is region B ($129); an unknown or missing country falls back to region C ($69).
        $this->withHeader('CF-IPCountry', 'BR')->get('/')->assertSee('data-region="B"', false)->assertSee('data-price>$129<', false);
        $this->withHeader('CF-IPCountry', 'XX')->get('/')->assertSee('data-region="C"', false)->assertSee('data-price>$69<', false);
        $this->withHeader('CF-IPCountry', 'not a country')->get('/')->assertSee('data-region="C"', false);
        $this->get('/')->assertSee('data-region="C"', false)->assertSee('data-price>$0<', false)->assertSee('free forever');
    }

    public function test_the_plan_cards_show_the_limits_and_packs(): void
    {
        $plans = collect(LandingController::plans())->keyBy('key');

        $this->assertSame(['free', 'basic', 'pro'], $plans->keys()->all());
        $this->assertSame(50, $plans['free']['students']);
        $this->assertNull($plans['basic']['staff']);
        $this->assertSame(40, $plans['pro']['storage_gb']);
        $this->assertNull($plans['free']['prices']['A']['monthly']);
        $this->assertSame(2500, $plans['pro']['packs']['C']['monthly']);
        $this->assertNull($plans['basic']['packs']['C']['monthly']);

        $this->get('/')->assertSee('Unlimited staff accounts')->assertSee('+500 students for', false);
    }

    public function test_a_hidden_plan_is_not_on_the_page(): void
    {
        Plan::query()->where('key', 'basic')->update(['is_active' => false]);

        $this->assertSame(['free', 'pro'], array_column(LandingController::plans(), 'key'));
        $this->get('/')->assertDontSee('>Basic', false);
    }

    public function test_numbers_stay_hidden_until_there_are_enough_real_schools(): void
    {
        config(['schoolms.landing.trust_min_schools' => 2]);
        $first = School::factory()->create();
        $this->people($first, 3);
        School::factory()->create(['is_demo' => true]);
        School::factory()->create(['status' => School::STATUS_SUSPENDED]);

        // One real open school: below the minimum, so no numbers at all.
        $this->assertNull(LandingController::trust());
        $this->get('/')->assertDontSee('SchoolMS in numbers');

        Cache::forget('landing.trust');
        $second = School::factory()->create();
        $people = $this->people($second, 2);
        // The same person in two schools counts once; a suspended membership does not count.
        app(CurrentSchool::class)->runAs($first, fn () => Membership::factory()->create(['user_id' => $people[0]->user_id]));
        app(CurrentSchool::class)->runAs($second, fn () => Membership::factory()->create(['status' => Membership::STATUS_SUSPENDED]));

        $this->assertSame(['schools' => 2, 'people' => 5], LandingController::trust());
        $this->get('/')->assertSee('SchoolMS in numbers')->assertSee('people use SchoolMS');
    }

    public function test_the_demo_section_needs_a_demo_address(): void
    {
        config(['schoolms.landing.demo_url' => '']);
        $this->get('/')->assertDontSee('id="demo"', false)->assertDontSee('Try the live demo');

        config(['schoolms.landing.demo_url' => 'https://demo.example.test/']);
        $this->get('/')
            ->assertSee('Try the live demo')
            ->assertSee('href="https://demo.example.test/sign-in?login=demo.teacher1"', false)
            ->assertSee('>'.DemoSeeder::PASSWORD.'</code>', false);
    }

    public function test_whatsapp_and_email_appear_only_when_set(): void
    {
        config(['schoolms.support.whatsapp' => '', 'schoolms.support.email' => '']);
        $this->get('/')->assertDontSee('wa.me', false)->assertDontSee('mailto:', false);

        config(['schoolms.support.whatsapp' => '254700000001', 'schoolms.support.email' => 'help@example.test']);
        $this->get('/')->assertSee('https://wa.me/254700000001', false)->assertSee('mailto:help@example.test', false);
    }

    public function test_the_page_has_no_inline_scripts(): void
    {
        $html = (string) $this->get('/')->getContent();

        // Only the JSON-LD block, which browsers do not run; the page script is a file (strict CSP).
        preg_match_all('/<script\b([^>]*)>/', $html, $scripts);
        $this->assertSame([' type="application/ld+json"'], $scripts[1]);
        $this->assertStringNotContainsString(' onclick=', $html);
    }

    public function test_every_landing_image_exists_and_has_a_size(): void
    {
        $html = (string) $this->get('/')->getContent();
        preg_match_all('/<img [^>]*>/', $html, $images);

        foreach ($images[0] as $img) {
            $this->assertMatchesRegularExpression('/ width="\d+" height="\d+"/', $img, $img);
            $this->assertMatchesRegularExpression('/ alt="/', $img, $img);
        }

        preg_match_all('#/landing/[a-z-]+-\d+\.webp#', $html, $files);
        $this->assertNotEmpty($files[0]);

        foreach (array_unique($files[0]) as $file) {
            $this->assertFileExists(public_path(ltrim($file, '/')));
        }
    }

    /**
     * @return list<Membership>
     */
    private function people(School $school, int $count): array
    {
        return app(CurrentSchool::class)->runAs($school, fn (): array => Membership::factory()->count($count)->create()->all());
    }
}
