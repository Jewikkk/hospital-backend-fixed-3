<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Transport + framing hardening for Nginx TLS termination.
 *
 * HSTS is sent only on HTTPS responses and deliberately WITHOUT
 * `preload` (per hospital policy: enable preload only after one stable
 * release on the canonical domain).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if ($request->secure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        }
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        // Defense-in-depth: ContentSecurityPolicy middleware already sets
        // these on web responses; ensure API responses carry them too.
        if (! $response->headers->has('X-Content-Type-Options')) {
            $response->headers->set('X-Content-Type-Options', 'nosniff');
        }
        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        return $response;
    }
}
