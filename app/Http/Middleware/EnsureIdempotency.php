<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Issue #50 Secure Design — Idempotency-Key support for mutating billing
 * endpoints (double-submit / retried POSTs must not create duplicates).
 *
 * Clients send `Idempotency-Key: <uuid>`; the first response with a
 * successful status (< 400) is replayed verbatim for 24h for the same
 * user + endpoint + key. Validation failures are never cached (the client
 * is expected to fix input and retry, possibly with a new key).
 *
 * Scope is per authenticated user + path: keys are not shared across
 * users or endpoints. Only a safe subset of the response is replayed
 * (status, body, Content-Type, Location) — session flash messages from
 * the original request are not replayed.
 */
class EnsureIdempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('Idempotency-Key', '');

        if ($key === '' || ! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        if (! preg_match('/^[A-Za-z0-9_-]{8,64}$/', $key)) {
            abort(422, 'Invalid Idempotency-Key header. Send 8-64 URL-safe characters.');
        }

        $cacheKey = 'idem:'.Auth::id().':'.$request->path().':'.$key;

        if (is_array($cached = Cache::get($cacheKey))) {
            return response($cached['content'] ?? '', $cached['status'] ?? 200)
                ->withHeaders($cached['headers'] ?? []);
        }

        /** @var Response $response */
        $response = $next($request);

        if ($response->getStatusCode() < 400) {
            $headers = [];
            foreach (['Content-Type', 'Location'] as $name) {
                if ($response->headers->has($name)) {
                    $headers[$name] = $response->headers->get($name);
                }
            }
            Cache::put($cacheKey, [
                'status' => $response->getStatusCode(),
                'content' => $response->getContent(),
                'headers' => $headers,
            ], now()->addDay());
        }

        return $response;
    }
}
