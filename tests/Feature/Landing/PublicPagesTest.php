<?php

declare(strict_types=1);

namespace Tests\Feature\Landing;

use App\Billing\PlatformSettings;
use App\Help\HelpCentre;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_privacy_and_terms_use_the_company_details(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('Privacy policy')->assertSee('run by SchoolMS')->assertSee('Support access');

        $company = app(PlatformSettings::class)->company();
        app(PlatformSettings::class)->setCompany(['name' => 'Kulmiss Tech Ltd', 'email' => 'privacy@example.test'] + $company);

        $this->get('/privacy')->assertSee('run by Kulmiss Tech Ltd')->assertSee('mailto:privacy@example.test', false);
        $this->get('/terms')->assertOk()->assertSee('Terms of use')->assertSee('run by Kulmiss Tech Ltd')->assertSee('Each access is recorded.');
    }

    public function test_robots_and_sitemap_list_the_public_pages(): void
    {
        $robots = $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $this->assertStringContainsString('Sitemap: '.url('/sitemap.xml'), (string) $robots->getContent());

        $sitemap = (string) $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8')->getContent();
        $xml = simplexml_load_string($sitemap);
        $this->assertNotFalse($xml);

        $urls = [];
        foreach ($xml->url as $url) {
            $urls[] = (string) $url->loc;
        }

        $this->assertContains(url('/'), $urls);
        $this->assertContains(url('/privacy'), $urls);
        $this->assertContains(url('/help/take-attendance'), $urls);
        $this->assertCount(4 + count(app(HelpCentre::class)->articles()), $urls);
    }

    public function test_the_help_centre_lists_and_shows_articles(): void
    {
        $this->get('/help')->assertOk()
            ->assertSee('Help centre')
            ->assertSee('Getting started')
            ->assertSee('href="/help/take-attendance"', false);

        $this->get('/help/take-attendance')->assertOk()
            ->assertSee('<h1>Take attendance</h1>', false)
            ->assertSee('width="390" height="844"', false)
            ->assertSee('More about teaching');

        $this->get('/help/no-such-article')->assertNotFound();
        $this->get('/help/Take_Attendance')->assertNotFound();
    }

    public function test_every_article_is_valid_and_its_links_and_pictures_work(): void
    {
        $help = app(HelpCentre::class);
        $slugs = array_column($help->articles(), 'slug');
        $this->assertGreaterThanOrEqual(10, count($slugs));

        foreach ($slugs as $slug) {
            $article = $help->find($slug);
            $this->assertNotNull($article);
            $this->assertNotSame('', $article['summary'], $slug);

            preg_match_all('#href="/help/([a-z0-9-]+)"#', $article['html'], $links);
            foreach ($links[1] as $target) {
                $this->assertContains($target, $slugs, "$slug links to a missing article [$target].");
            }

            preg_match_all('#src="(/[^"]+)"#', $article['html'], $pictures);
            foreach ($pictures[1] as $picture) {
                $this->assertFileExists(public_path(ltrim($picture, '/')), "$slug shows a missing picture.");
            }
        }
    }

    public function test_article_text_cannot_carry_html_or_unsafe_links(): void
    {
        $dir = sys_get_temp_dir().'/help-'.uniqid();
        mkdir($dir);
        file_put_contents($dir.'/bad.md', "---\ntitle: Bad\ntopic: start\n---\n<script>alert(1)</script>\n\n[click](javascript:alert(1))\n\n<img src=x onerror=alert(1)>\n");

        $html = (new HelpCentre($dir))->find('bad')['html'] ?? '';

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringNotContainsString('javascript:', $html);

        unlink($dir.'/bad.md');
        rmdir($dir);
    }

    public function test_screenshots_get_their_size_and_only_the_first_loads_at_once(): void
    {
        $html = HelpCentre::sizeImages('<p><img src="/landing/money-800.webp" alt="Money" /></p><p><img src="/landing/portal-390.webp" alt="Portal" /></p><p><img src="/landing/missing-800.webp" alt="Gone" /></p>');

        $this->assertStringContainsString('<img src="/landing/money-800.webp" alt="Money" width="800" height="500" srcset="/landing/money-560.webp 560w, /landing/money-800.webp 800w, /landing/money-1600.webp 1600w" sizes="(min-width: 768px) 720px, 92vw" decoding="async" />', $html);
        $this->assertStringContainsString('<img src="/landing/portal-390.webp" alt="Portal" width="390" height="844" srcset="/landing/portal-390.webp 390w, /landing/portal-780.webp 780w" sizes="256px" loading="lazy" decoding="async" class="shot-phone" />', $html);
        $this->assertStringContainsString('<img src="/landing/missing-800.webp" alt="Gone" />', $html);
    }

    public function test_in_production_a_changed_article_is_shown_at_once(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        $dir = sys_get_temp_dir().'/help-cache-'.uniqid();
        mkdir($dir);
        file_put_contents($dir.'/one.md', "---\ntitle: First words\ntopic: start\n---\nText\n");
        $help = new HelpCentre($dir);
        $this->assertSame('First words', $help->articles()[0]['title']);

        // An update (deploy) changes the article and adds one.
        file_put_contents($dir.'/one.md', "---\ntitle: New words\ntopic: start\n---\nMore text\n");
        touch($dir.'/one.md', time() + 5);
        file_put_contents($dir.'/two.md', "---\ntitle: Second\ntopic: start\n---\nText\n");

        $this->assertSame(['New words', 'Second'], array_column($help->articles(), 'title'));

        array_map('unlink', glob($dir.'/*') ?: []);
        rmdir($dir);
    }

    public function test_the_video_slot_shows_a_youtube_video_only_when_filled(): void
    {
        $article = HelpCentre::parse('one', "---\ntitle: One\ntopic: start\nvideo: dQw4w9WgXcQ\n---\nText\n");
        $this->assertSame('dQw4w9WgXcQ', $article['video']);
        $this->assertNull(HelpCentre::parse('two', "---\ntitle: Two\ntopic: start\nvideo:\n---\nText\n")['video']);

        $this->expectException(\InvalidArgumentException::class);
        HelpCentre::parse('three', "---\ntitle: Three\ntopic: start\nvideo: https://evil.test/x\n---\nText\n");
    }

    public function test_a_broken_article_header_is_refused(): void
    {
        foreach ([
            ['ok', "no header at all\n"],
            ['ok', "---\ntitle: X\ntopic: nope\n---\nText\n"],
            ['ok', "---\ntitle: X\ntopic: start\nfor: aliens\n---\nText\n"],
            ['ok', "---\ntopic: start\n---\nText\n"],
            ['Bad_Name', "---\ntitle: X\ntopic: start\n---\nText\n"],
        ] as [$slug, $text]) {
            try {
                HelpCentre::parse($slug, $text);
                $this->fail("Should refuse: $slug ".json_encode($text));
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
