<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Tests\TestCase;

final class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_every_kind_of_answer_has_the_safety_headers(): void
    {
        foreach (['/', '/sign-in', '/help', '/api/v1/ping', '/up', '/robots.txt'] as $path) {
            $response = $this->get($path);
            $response->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
                ->assertHeader('Content-Security-Policy', SecurityHeaders::policy())
                ->assertHeaderMissing('X-Powered-By');
            $this->assertStringContainsString('camera=(self)', (string) $response->headers->get('Permissions-Policy'), $path);
        }
    }

    public function test_the_policy_allows_only_our_own_scripts(): void
    {
        $policy = SecurityHeaders::policy();

        $this->assertStringContainsString("script-src 'self';", $policy);
        $this->assertStringNotContainsString("'unsafe-eval'", $policy);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
    }

    public function test_https_only_is_asked_on_the_real_server_over_https(): void
    {
        $this->get('/api/v1/ping')->assertHeaderMissing('Strict-Transport-Security');

        $this->app->detectEnvironment(fn (): string => 'production');
        $this->get('https://localhost/api/v1/ping')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        $this->get('http://localhost/api/v1/ping')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_behind_a_trusted_proxy_https_and_the_visitor_ip_are_known(): void
    {
        // bootstrap/app.php reads TRUSTED_PROXIES at boot; the middleware it adds trusts every proxy for "*".
        $middleware = new TrustProxies;
        TrustProxies::at('*');
        $request = Request::create('http://localhost/api/v1/ping', 'GET', server: [
            'REMOTE_ADDR' => '172.70.1.1', 'HTTP_X_FORWARDED_FOR' => '196.188.5.9', 'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);
        $middleware->handle($request, fn () => response('ok'));

        $this->assertTrue($request->isSecure());
        $this->assertSame('196.188.5.9', $request->ip());
        TrustProxies::flushState();
    }

    public function test_the_policy_can_be_switched_off_for_debugging(): void
    {
        config(['schoolms.security.csp' => false]);

        $this->get('/api/v1/ping')->assertHeaderMissing('Content-Security-Policy')->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_sensitive_account_actions_are_rate_limited(): void
    {
        foreach (['api.v1.auth.password', 'api.v1.two-factor.confirm', 'api.v1.two-factor.disable', 'api.v1.auth.reset', 'api.v1.auth.forgot', 'api.v1.signup'] as $name) {
            $route = app('router')->getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $limits = array_filter($route->gatherMiddleware(), fn ($m): bool => is_string($m) && str_starts_with($m, 'throttle:'));
            $this->assertNotEmpty($limits, "$name has no rate limit");
        }
    }
}
