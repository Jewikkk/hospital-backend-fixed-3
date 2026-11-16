<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Controller;
use App\Models\UserAccountRequest;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ingest for partner account-creation requests (SPRS / IBMS / Core HR). A machine
 * token holding only the `account-requests:ingest` Sanctum ability can
 * push data here — and nowhere else: this endpoint never creates, updates
 * or locks a user. The account itself is created by a System Administrator
 * on the Users & Roles screen (AdminController::storeUser), which is where
 * the pending request is then marked Converted.
 *
 * This route deliberately sits OUTSIDE the `module:admin` group so a
 * least-privilege integration account can reach it.
 */
class AccountRequestController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            // Fixed partner allow-list — see UserAccountRequest::SOURCES.
            'source' => ['required', 'string', Rule::in(UserAccountRequest::SOURCES)],
            // Partner's own reference. Present → idempotent retries return
            // the original request instead of creating a duplicate.
            'external_ref' => ['nullable', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'emp_id' => ['required', 'string', 'max:50'],
            'department' => ['required', 'string', 'max:255'],
            // Advisory only — the admin picks the role when creating the account.
            'suggested_role' => ['nullable', 'string', Rule::in(AdminController::assignableRoles())],
            // Stored verbatim for review; no shape imposed on partners.
            'payload' => ['nullable', 'array'],
        ]);

        $fields = [
            'source' => $validated['source'],
            'external_ref' => $validated['external_ref'] ?? null,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'emp_id' => $validated['emp_id'],
            'department' => $validated['department'],
            'suggested_role' => $validated['suggested_role'] ?? null,
            'payload' => $validated['payload'] ?? $request->json()->all(),
        ];

        // Idempotent retry: a request already received for the same
        // (source, external_ref) is returned as-is, whatever its status —
        // the partner gets a stable answer instead of a duplicate row.
        if ($fields['external_ref'] !== null) {
            $existing = UserAccountRequest::where('source', $fields['source'])
                ->where('external_ref', $fields['external_ref'])
                ->first();

            if ($existing) {
                return response()->json([
                    'message' => 'Account request already received.',
                    'data' => $this->present($existing),
                ], 200);
            }
        }

        try {
            $accountRequest = UserAccountRequest::create($fields);
        } catch (UniqueConstraintViolationException) {
            // Two concurrent pushes with the same ref raced past the check
            // above; the unique index (source, external_ref) decided. The
            // winner already answered, so hand back the stored row.
            $accountRequest = UserAccountRequest::where('source', $fields['source'])
                ->where('external_ref', $fields['external_ref'])
                ->firstOrFail();

            return response()->json([
                'message' => 'Account request already received.',
                'data' => $this->present($accountRequest),
            ], 200);
        }

        AuditLogger::log(
            "Account creation request received from {$accountRequest->source}",
            'Administration',
            [
                'source' => $accountRequest->source,
                'external_ref' => $accountRequest->external_ref,
                'candidate_email' => $accountRequest->email,
                'candidate_emp_id' => $accountRequest->emp_id,
                'suggested_role' => $accountRequest->suggested_role,
            ],
            'Info', 'Success', $request->user()
        );

        return response()->json([
            'message' => 'Account request received. A System Administrator will review it on the Users & Roles screen.',
            'data' => $this->present($accountRequest),
        ], 201);
    }

    /**
     * Lean projection for integrators — the full verbatim payload stays in
     * the database, not in the API response.
     *
     * @return array<string, mixed>
     */
    private function present(UserAccountRequest $accountRequest): array
    {
        return [
            'id' => $accountRequest->id,
            'source' => $accountRequest->source,
            'external_ref' => $accountRequest->external_ref,
            'name' => $accountRequest->name,
            'email' => $accountRequest->email,
            'emp_id' => $accountRequest->emp_id,
            'department' => $accountRequest->department,
            'suggested_role' => $accountRequest->suggested_role,
            'status' => $accountRequest->status,
            'converted_user_id' => $accountRequest->converted_user_id,
            'created_at' => $accountRequest->created_at?->toIso8601String(),
        ];
    }
}
