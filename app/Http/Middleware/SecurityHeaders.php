<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Safety headers on every answer (Phase 9 security review, OWASP): no framing, no MIME
 * guessing, a strict referrer, only the browser features we use (camera for QR scans),
 * HTTPS-only on the real server, and a Content Security Policy that allows only our own
 * scripts. A response that already sets its own policy (private files) keeps it.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->remove('X-Powered-By');

        // PHP adds its own "X-Powered-By" when it sends the answer (also expose_php=Off on the server).
        if (! headers_sent() && PHP_SAPI !== 'cli') {
            header_remove('X-Powered-By');
        }

        if ($request->isSecure() && app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (self::cspOn() && ! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', self::policy());
        }

        return $response;
    }

    /** On unless switched off; never while the Vite dev server runs (it injects its own scripts). */
    public static function cspOn(): bool
    {
        return (bool) config('schoolms.security.csp') && ! Vite::isRunningHot();
    }

    public static function policy(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            // React and the UI kit set style attributes; no script can run from a style.
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "media-src 'self' blob:",
            "worker-src 'self'",
            "manifest-src 'self'",
            // Help centre videos only.
            'frame-src https://www.youtube-nocookie.com',
            "frame-ancestors 'none'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);
    }
}
