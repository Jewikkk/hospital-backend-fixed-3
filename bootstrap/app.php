<?php

use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\EnsureUserCanAccessModule;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Nginx is the sole TLS terminator (see docs/deploy/nginx-hims.conf).
        // Trust only configured proxies so $request->ip()/secure() can't be
        // spoofed via X-Forwarded-For (issue #50 close-out). Set
        // TRUSTED_PROXIES=127.0.0.1 in prod (comma-separated for more).
        $trusted = env('TRUSTED_PROXIES', '127.0.0.1');
        $middleware->trustProxies(
            at: $trusted === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', (string) $trusted)))),
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
        );

        // Sanctum: lets the api guard authenticate first-party SPA/
        // mobile requests via the session cookie in addition to bearer
        // tokens, and keeps CSRF verification for stateful requests.
        $middleware->statefulApi();

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'module' => EnsureUserCanAccessModule::class,
            'session.timeout' => \App\Http\Middleware\EnsureSessionTimeout::class,
            'mfa.enrolled' => \App\Http\Middleware\EnsureMfaEnrolled::class,
            // Patient Portal gates (separate guard + session from staff).
            'portal.auth' => \App\Http\Middleware\PortalAuthenticate::class,
            'portal.guest' => \App\Http\Middleware\RedirectIfPortalAuthenticated::class,
            'portal.active' => \App\Http\Middleware\EnsurePatientIsActive::class,
            'portal.linked' => \App\Http\Middleware\EnsurePatientLinked::class,
            'portal.timeout' => \App\Http\Middleware\EnsurePatientSessionTimeout::class,
            'portal.verified' => \App\Http\Middleware\EnsurePatientVerified::class,
            // Issue #50 Secure Design.
            'idempotency' => EnsureIdempotency::class,
        ]);

        // CSP report-only + hardening headers on every web (HTML) response.
        // ApplyDisplaySettings first so timezone/locale are set before
        // session timeouts, controllers, and views run.
        $middleware->web(append: [
            ContentSecurityPolicy::class,
            SecurityHeaders::class,
        ]);
        $middleware->web(prepend: [
            \App\Http\Middleware\ApplyDisplaySettings::class,
            \App\Http\Middleware\EnsureNotInMaintenance::class,
        ]);

        // API responses skip CSP (no HTML) but still get HSTS + framing guards.
        $middleware->api(append: [
            SecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
