<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * "throttle:N,M" with a separate count for each route. Laravel's own unnamed limits share one count
 * per person across every limited route, so typing in a search box (60 a minute) could use up a
 * small limit elsewhere (a logo upload, 20 a minute). Named limiters work as before.
 */
final class ThrottlePerRoute extends ThrottleRequests
{
    /**
     * @param  Request  $request
     */
    protected function resolveRequestSignature($request): string
    {
        $route = $request->route();
        $name = $route === null ? '' : ($route->getName() ?? $request->method().' '.$route->uri());

        return parent::resolveRequestSignature($request).'|'.sha1($name);
    }
}
