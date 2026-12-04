<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A signed-out call to the API always gets a clean 401, even without a JSON "Accept" header. */
final class SignedOutApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_out_api_calls_get_401_not_a_server_error(): void
    {
        $this->get('/api/v1/auth/me')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
        $this->get('/api/v1/payroll/runs', ['Accept' => 'text/html'])->assertUnauthorized();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
