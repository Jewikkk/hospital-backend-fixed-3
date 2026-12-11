<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UserAccountRequest;
use App\Services\AuditLogger;
use App\Services\FleetApiException;
use App\Services\FleetApiService;
use App\Services\SupplyChainApiException;
use App\Services\SupplyChainApiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Web-side actions on partner account-creation requests. The review
 * itself happens through the normal Add User flow (AdminController::
 * storeUser, which marks the request Converted) — this controller only
 * owns the "not going to create this" path.
 */
class AccountRequestController extends Controller
{
    /**
     * Dismiss a pending request — the admin declined to create the
     * account. Soft state change (Dismissed + reviewer + optional reason),
     * never a delete, so the decision stays auditable.
     */
    public function dismiss(Request $request, UserAccountRequest $accountRequest, SupplyChainApiService $supplyChain, FleetApiService $fleet): RedirectResponse
    {
        abort_unless(auth()->user()->canEditModule('admin'), 403, 'You do not have permission to manage account requests.');

        // Converted requests are already closed (they became an account);
        // re-dismissing them would corrupt the record of what happened.
        if ($accountRequest->status !== UserAccountRequest::STATUS_PENDING) {
            return back()->withErrors(['account_request' => "This request is already {$accountRequest->status}. Only pending requests can be dismissed."]);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        // LOG1's queue is authoritative for these requests: also reject it
        // there. Best-effort — local dismiss still records the decision.
        if ($accountRequest->source === 'supplychain') {
            $requestNumber = $this->requestNumber($accountRequest);
            if ($requestNumber !== null) {
                try {
                    $supplyChain->rejectAccountRequest(
                        $requestNumber,
                        (string) ($validated['reason'] ?? 'Rejected in HIMS'),
                        (string) $request->user()->name,
                    );
                } catch (SupplyChainApiException $e) {
                    AuditLogger::log(
                        "Supply Chain reject failed for {$accountRequest->name}: ".$e->getMessage(),
                        'Administration',
                        ['source' => 'supplychain', 'external_ref' => $accountRequest->external_ref, 'error' => $e->getMessage()],
                        'Warning', 'Failed', $request->user()
                    );
                }
            }
        }

        // Same reject leg for LOG2's queue (source=fleet).
        $fleetRejectPending = false;
        if ($accountRequest->source === 'fleet') {
            $requestNumber = $this->requestNumber($accountRequest);
            if ($requestNumber !== null) {
                try {
                    $fleet->rejectAccountRequest(
                        $requestNumber,
                        (string) ($validated['reason'] ?? 'Rejected in HIMS'),
                        (string) $request->user()->name,
                    );
                } catch (FleetApiException $e) {
                    // The HIMS decision still stands, but LOG2 never heard
                    // it — flag the local row so `fleet:retry-rejects` can
                    // recover the callback later instead of losing it.
                    $fleetRejectPending = true;
                    AuditLogger::log(
                        "Fleet Management reject failed for {$accountRequest->name} (recovery pending): ".$e->getMessage(),
                        'Administration',
                        ['source' => 'fleet', 'external_ref' => $accountRequest->external_ref, 'error' => $e->getMessage()],
                        'Warning', 'Failed', $request->user()
                    );
                }
            }
        }

        $payload = is_array($accountRequest->payload) ? $accountRequest->payload : [];
        if ($fleetRejectPending) {
            $payload['fleet_reject_pending'] = true;
        }

        $accountRequest->forceFill([
            'status' => UserAccountRequest::STATUS_DISMISSED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'dismiss_reason' => $validated['reason'] ?? null,
            'payload' => $payload,
        ])->save();

        AuditLogger::log(
            "Dismissed account creation request from {$accountRequest->source} for {$accountRequest->name}",
            'Administration',
            [
                'source' => $accountRequest->source,
                'external_ref' => $accountRequest->external_ref,
                'candidate_email' => $accountRequest->email,
                'candidate_emp_id' => $accountRequest->emp_id,
                'reason' => $validated['reason'] ?? null,
            ],
            'Info', 'Success', $request->user()
        );

        return back()->with('status', "Request for {$accountRequest->name} dismissed.");
    }

    private function requestNumber(UserAccountRequest $accountRequest): ?string
    {
        $payload = $accountRequest->payload;
        if (is_array($payload)) {
            $n = $payload['request_number'] ?? $payload['requestNumber'] ?? $payload['request_id'] ?? null;
            if (is_string($n) && $n !== '') {
                return $n;
            }
        }

        return $accountRequest->external_ref ?: null;
    }
}
