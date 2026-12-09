<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class SpaShellTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_deep_links_serve_the_app_shell(): void
    {
        // "/" is the landing page for visitors (tests/Feature/Landing); the installed app opens "/?source=pwa".
        foreach (['/?source=pwa', '/students/123', '/offline-shell', '/sign-in'] as $path) {
            $this->get($path)
                ->assertOk()
                ->assertSee('<div id="app"></div>', false)
                ->assertSee('/manifest.webmanifest', false);
        }
    }

    public function test_api_and_health_are_not_the_app(): void
    {
        $this->get('/up')->assertOk()->assertDontSee('<div id="app"></div>', false);
        $this->getJson('/api/v1/nothing-here')->assertNotFound();
    }

    public function test_opera_mini_gets_a_friendly_message(): void
    {
        $this->withHeader('User-Agent', 'Opera/9.80 (Android; Opera Mini/36.2.2254/119.132; U; id) Presto/2.12.423 Version/12.16')
            ->get('/sign-in')
            ->assertOk()
            ->assertSee('Please open this page in Chrome')
            ->assertDontSee('<div id="app"></div>', false);
    }

    public function test_the_service_worker_lists_built_files(): void
    {
        $response = $this->get('/sw.js')->assertOk()->assertHeader('Service-Worker-Allowed', '/');

        $this->assertStringContainsString('application/javascript', (string) $response->headers->get('Content-Type'));
        $this->assertStringNotContainsString('__ASSETS__', $response->getContent() ?: '');
        $this->assertStringNotContainsString('__VERSION__', $response->getContent() ?: '');
    }

    public function test_the_web_manifest_and_icons_exist(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);

        $this->assertSame('SchoolMS', $manifest['name']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
    }
}
