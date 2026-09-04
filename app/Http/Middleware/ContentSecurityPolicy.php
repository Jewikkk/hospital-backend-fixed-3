<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Issue #50 Secure Design — Content-Security-Policy hardening.
 *
 * Sent as **Report-Only** (not enforcing): the app legitimately uses
 * inline event handlers (onclick confirm dialogs) and third-party CDNs,
 * which a strict `script-src` without 'unsafe-inline' would break.
 * Report-Only gives violation visibility via the csp.report endpoint
 * without breaking the UI.
 *
 * Upgrade path to enforcing (no unsafe-inline): move all inline handlers
 * into external JS (or unsafe-hashes), then flip Report-Only to the
 * enforcing header. object-src/base-uri/form-action/frame-ancestors are
 * already at their strict values.
 */
class ContentSecurityPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $policy = implode('; ', [
            "default-src 'self'",
            "script-src 'self' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
            "font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com",
            "img-src 'self' data:",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            'report-uri '.route('csp.report'),
        ]);

        $response->headers->set('Content-Security-Policy-Report-Only', $policy);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        return $response;
    }
}
