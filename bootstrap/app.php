<?php

use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\EnsureUserCanAccessModule;
use App\Http\Middleware\EnsureUserIsActive;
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
        // Sanctum: lets the api guard authenticate first-party SPA/
        // mobile requests via the session cookie in addition to bearer
        // tokens, and keeps CSRF verification for stateful requests.
        $middleware->statefulApi();

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'module' => EnsureUserCanAccessModule::class,
            'session.timeout' => \App\Http\Middleware\EnsureSessionTimeout::class,
            // Issue #50 Secure Design.
            'idempotency' => EnsureIdempotency::class,
        ]);

        // CSP report-only + hardening headers on every web (HTML) response.
        $middleware->web(append: [
            ContentSecurityPolicy::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
