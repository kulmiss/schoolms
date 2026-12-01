<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\InteractsWithSchools;

abstract class TestCase extends BaseTestCase
{
    use InteractsWithSchools;

    /**
     * Calls the API like the React app does (same-site, with a session cookie).
     */
    protected function fromApp(): static
    {
        return $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost/']);
    }
}
