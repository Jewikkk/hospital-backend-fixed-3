<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Transport + framing + cache hardening for Nginx TLS termination.
 *
 * HSTS is sent only on HTTPS responses and deliberately WITHOUT
 * `preload` (per hospital policy: enable preload only after one stable
 * release on the canonical domain).
 *
 * Cache policy: every dynamic response (HTML + API) is marked no-store.
 * Logout destroys the server session, but without this header the
 * browser would keep the last panel in its disk cache and re-render it
 * on Back without any request reaching the server - the auth redirect
 * would never fire. Endpoints that choose their own no-store policy
 * (e.g. streaming downloads) are left untouched.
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
        // Value-based check: Symfony pre-populates Cache-Control with an
        // empty value on every response, and streaming downloads already
        // declare no-store themselves (see AdminController backup export).
        // Chrome 117+ may still bfcache no-store pages within a session;
        // the session-guard script loaded by the app/portal layouts
        // reloads restored pages, which re-requests and lets the auth
        // middleware bounce logged-out users to the login page.
        $cacheControl = (string) $response->headers->get('Cache-Control', '');
        if (! str_contains($cacheControl, 'no-store')) {
            $response->headers->set(
                'Cache-Control',
                'no-store, no-cache, must-revalidate, max-age=0, private'
            );
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }
}
