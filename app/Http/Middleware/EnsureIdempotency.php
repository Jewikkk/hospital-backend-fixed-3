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
 * A hidden `_idem_key` input is accepted as well, because a plain HTML form
 * cannot set request headers and every billing POST in this application is a
 * form. Without it the middleware was inert for all of them: a double-clicked
 * "Record Payment" posted twice and was charged twice.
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
        // The header wins; the form field is the browser-reachable path.
        $key = (string) ($request->header('Idempotency-Key')
            ?: $request->input('_idem_key')
            ?: '');

        if ($key === '' || ! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        if (! preg_match('/^[A-Za-z0-9_-]{8,64}$/', $key)) {
            abort(422, 'Invalid Idempotency-Key. Send 8-64 URL-safe characters.');
        }

        $cacheKey = 'idem:'.Auth::id().':'.$request->path().':'.$key;

        if (is_array($cached = Cache::get($cacheKey))) {
            $status = (int) ($cached['status'] ?? 200);

            // Controllers answer a form post with a redirect carrying a flash
            // message. The cached copy has no flash, so replaying it raw
            // would drop the user on the page with no confirmation at all.
            // Re-issue the redirect and say what happened instead.
            if ($status >= 300 && $status < 400 && $cached['headers']['Location'] ?? null) {
                return redirect()->to($cached['headers']['Location'])
                    ->with('status', 'That was already recorded — this duplicate submission was ignored.');
            }

            return response($cached['content'] ?? '', $status)
                ->withHeaders($cached['headers'] ?? []);
        }

        /** @var Response $response */
        $response = $next($request);

        // A rejected form is a 302 back with errors flashed to the session,
        // not a 4xx — so the status check alone would cache the error page and
        // the user could never resubmit a corrected version under the same
        // key. Only a genuinely successful response is worth replaying.
        $rejected = $request->hasSession() && $request->session()->has('errors');

        if ($response->getStatusCode() < 400 && ! $rejected) {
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
