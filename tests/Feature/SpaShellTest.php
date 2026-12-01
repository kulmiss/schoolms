<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class SpaShellTest extends TestCase
{
    public function test_root_serves_the_app_shell(): void
    {
        $this->withoutVite();

        $this->get('/')
            ->assertOk()
            ->assertSee('<div id="app"></div>', false);
    }

    public function test_deep_links_serve_the_app_shell(): void
    {
        $this->withoutVite();

        $this->get('/students/123')->assertOk()->assertSee('<div id="app"></div>', false);
    }

    public function test_health_endpoint_is_not_the_spa(): void
    {
        $this->get('/up')->assertOk()->assertDontSee('<div id="app"></div>', false);
    }
}
