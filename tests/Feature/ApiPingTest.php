<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class ApiPingTest extends TestCase
{
    public function test_api_v1_ping_returns_json(): void
    {
        $this->getJson('/api/v1/ping')->assertOk()->assertExactJson(['ok' => true]);
    }
}
