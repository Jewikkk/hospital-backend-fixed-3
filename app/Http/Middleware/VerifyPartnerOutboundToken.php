<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates a partner SYSTEM calling HIMS (e.g. PatientCare → EMRS).
 *
 * Per the partner guide this direction uses an outbound Bearer token, an
 * Idempotency-Key and a request id — never a human session or a Sanctum user
 * token. A logged-in staff session is explicitly rejected so a browser can
 * never forge a partner callback.
 */
class VerifyPartnerOutboundToken
{
    public function handle(Request $request, Closure $next, string $partner): Response
    {
        $expected = (string) config("integrations.partners.{$partner}.outbound_token", '');
        $provided = $request->bearerToken();

        if ($expected === '' || $provided === null || ! hash_equals($expected, $provided)) {
            return $this->error($request, 'unauthorized', 'A valid partner outbound token is required.', 401);
        }

        // Human sessions/tokens must not satisfy a machine-to-machine route.
        if ($request->user() !== null || ($request->hasSession() && $request->session()->has('login_web_'.sha1('web')))) {
            return $this->error($request, 'forbidden', 'Human sessions are not accepted on partner routes.', 403);
        }

        return $next($request);
    }

    private function error(Request $request, string $code, string $message, int $status): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => $code,
            'message' => $message,
            'request_id' => $request->header('X-Request-ID'),
        ], $status);
    }
}
