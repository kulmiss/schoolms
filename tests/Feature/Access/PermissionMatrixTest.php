<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Access\DefaultRoles;
use App\Models\Plan;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every role x every protected API route, found automatically.
 * A route with "can:X" must answer 403 exactly when the role lacks X.
 */
final class PermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return iterable<string, array{string}>
     */
    public static function roles(): iterable
    {
        foreach (array_keys(DefaultRoles::definitions()) as $role) {
            yield $role => [$role];
        }
    }

    /**
     * @return list<array{method: string, uri: string, permission: string}>
     */
    private function protectedRoutes(): array
    {
        $routes = [];

        foreach (Router::getRoutes() as $route) {
            /** @var Route $route */
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                    $routes[] = [
                        'method' => $route->methods()[0],
                        'uri' => '/'.preg_replace('/\{[^}]+\}/', (string) Str::ulid(), $route->uri()),
                        'permission' => Str::after($middleware, 'can:'),
                    ];
                }
            }
        }

        return $routes;
    }

    public function test_there_are_protected_routes(): void
    {
        $this->assertGreaterThan(5, count($this->protectedRoutes()));
    }

    #[DataProvider('roles')]
    public function test_role_gets_403_exactly_when_it_lacks_the_permission(string $role): void
    {
        // Pro plan: every module is on, so only the rights decide (plans are tested elsewhere).
        $school = $this->makeSchool(['plan_id' => Plan::query()->where('key', 'pro')->value('id')]);
        $user = $this->withRole($school, $role);
        // The role as installed in this school: core defaults plus every module's defaults.
        $permissions = $this->inSchool($school, fn () => Role::query()->where('key', $role)->firstOrFail()->permissions);

        foreach ($this->protectedRoutes() as $route) {
            $allowed = $permissions === ['*'] || in_array($route['permission'], $permissions, true);
            $status = $this->actingAs($user)->fromApp()->json($route['method'], $route['uri'])->getStatusCode();

            if ($allowed) {
                $this->assertNotSame(403, $status, "$role should reach {$route['method']} {$route['uri']}");
            } else {
                $this->assertSame(403, $status, "$role must NOT reach {$route['method']} {$route['uri']}");
            }
        }
    }

    public function test_a_member_of_another_school_is_refused_everywhere(): void
    {
        [$mine, $other] = [$this->makeSchool(), $this->makeSchool()];
        $this->withRole($other, DefaultRoles::OWNER);
        $owner = $this->withRole($mine, DefaultRoles::OWNER);

        foreach ($this->protectedRoutes() as $route) {
            $status = $this->actingAs($owner)->fromApp()
                ->json($route['method'], $route['uri'], [], ['X-School' => $other->ulid])
                ->getStatusCode();

            $this->assertSame(403, $status, "{$route['method']} {$route['uri']}");
        }
    }
}
