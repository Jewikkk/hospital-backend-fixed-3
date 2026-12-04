<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Finance\BillingReportResource;
use App\Services\FinanceBillingReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * FIN-CORE → HIMS (reconciliation pull).
 *
 * A machine Bearer token is checked here rather than through a shared partner
 * middleware, so this contract stands on its own. Human sessions and Sanctum
 * user tokens are rejected: a browser must never be able to read the ledger
 * through a partner endpoint.
 */
class FinanceIntegrationController extends Controller
{
    public function billingReport(Request $request, FinanceBillingReport $report): JsonResponse
    {
        if ($denied = $this->authorize($request)) {
            return $denied;
        }

        $filters = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'department' => ['nullable', 'string', 'max:255'],
            'payer' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['nullable', 'string', 'max:255'],
        ]);

        return (new BillingReportResource([
            'request_id' => $request->header('X-Request-ID'),
            'generated_at' => now()->toIso8601String(),
            'data' => $report->build($filters),
        ]))->response();
    }

    private function authorize(Request $request): ?JsonResponse
    {
        $expected = (string) config('finance.inbound_token', '');
        $provided = $request->bearerToken();

        if ($expected === '' || $provided === null || ! hash_equals($expected, $provided)) {
            return $this->error($request, 'unauthorized', 'A valid FIN-CORE bearer token is required.', 401);
        }

        if ($request->user() !== null || ($request->hasSession() && $request->session()->has('login_web_'.sha1('web')))) {
            return $this->error($request, 'forbidden', 'Human sessions are not accepted on partner routes.', 403);
        }

        return null;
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
