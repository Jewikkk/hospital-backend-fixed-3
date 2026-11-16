<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UserAccountRequest;
use App\Services\AuditLogger;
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
    public function dismiss(Request $request, UserAccountRequest $accountRequest): RedirectResponse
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

        $accountRequest->forceFill([
            'status' => UserAccountRequest::STATUS_DISMISSED,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'dismiss_reason' => $validated['reason'] ?? null,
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
}
