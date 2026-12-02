<?php

namespace App\Http\Controllers\Api\Integration;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserAccountRequest;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * HR1 (Core HR) -> HIMS employee push: POST /api/employees/sync.
 *
 * HR1 pushes its employee roster with a shared integration key sent as
 * both `x-api-key` and `Authorization: Bearer <key>` (see
 * HR1_INTEGRATION_API_KEY). Machine-to-machine; no Sanctum token involved.
 *
 * Employees become pending account requests (source = 'corehr') — the same
 * review pipeline as every other partner ingest; nothing here creates,
 * updates or locks a user. A System Administrator reviews them on
 * Users & Roles exactly like SPRS / IBMS / manual Core HR requests.
 *
 * Idempotency: (source, external_ref) is unique. 'USR-2' normalises to
 * 'HR1-2' so a push deduplicates against the read-only DB import
 * (Hr1AccountImportService) for the same employee. Re-pushing the same
 * roster is a no-op for rows already received.
 */
class EmployeeSyncController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        // Shared-key check first — constant-time, before any validation.
        $expected = (string) config('corehr.sync.inbound_key', '');
        $provided = trim((string) $request->header('x-api-key', ''));
        $bearer = trim((string) $request->header('Authorization', ''));
        if (str_starts_with($bearer, 'Bearer ')) {
            $bearer = trim(substr($bearer, 7));
        }
        $candidate = $provided !== '' ? $provided : $bearer;

        if ($expected === '') {
            return response()->json([
                'message' => 'Employee sync is not configured (HR1_INTEGRATION_API_KEY is empty).',
            ], 503);
        }

        if ($candidate === '' || ! hash_equals($expected, $candidate)) {
            return response()->json(['message' => 'Invalid integration key.'], 401);
        }

        $validated = $request->validate([
            'data' => ['required', 'array', 'min:1', 'max:500'],
            'data.*.employeeId' => ['required', 'string', 'max:100'],
            'data.*.firstName' => ['nullable', 'string', 'max:100'],
            'data.*.lastName' => ['nullable', 'string', 'max:100'],
            'data.*.middleName' => ['nullable', 'string', 'max:100'],
            'data.*.suffix' => ['nullable', 'string', 'max:50'],
            'data.*.email' => ['required', 'email', 'max:255'],
            'data.*.department' => ['nullable', 'string', 'max:255'],
            'data.*.position' => ['nullable', 'string', 'max:255'],
            'data.*.employmentType' => ['nullable', 'string', 'max:100'],
            'data.*.employmentStatus' => ['nullable', 'string', 'max:100'],
            'data.*.status' => ['nullable', 'string', 'max:50'],
            'data.*.hireDate' => ['nullable', 'string', 'max:50'],
            'data.*.updatedAt' => ['nullable', 'string', 'max:100'],
            'source' => ['nullable', 'string', 'max:50'],
            'system' => ['nullable', 'string', 'max:50'],
            'sentAt' => ['nullable', 'string', 'max:100'],
            'count' => ['nullable', 'integer'],
            'meta' => ['nullable', 'array'],
        ]);

        $created = 0;
        $alreadyReceived = 0;
        $skippedExistingUser = 0;
        $rejected = [];

        foreach ($validated['data'] as $index => $employee) {
            $employeeId = trim($employee['employeeId']);
            $externalRef = $this->externalRef($employeeId);

            $name = trim(preg_replace(
                '/\s+/',
                ' ',
                trim(implode(' ', array_filter([
                    trim((string) ($employee['firstName'] ?? '')),
                    trim((string) ($employee['middleName'] ?? '')),
                    trim((string) ($employee['lastName'] ?? '')),
                    trim((string) ($employee['suffix'] ?? '')),
                ])))
            ));
            $email = strtolower(trim($employee['email']));

            if ($name === '') {
                $rejected[] = ['index' => $index, 'employeeId' => $employeeId, 'reason' => 'missing name'];

                continue;
            }

            // Employees HR1 no longer considers active don't enter the queue.
            $status = strtolower(trim((string) ($employee['status'] ?? 'active')));
            if ($status !== '' && $status !== 'active') {
                $rejected[] = ['index' => $index, 'employeeId' => $employeeId, 'reason' => 'not active in HR1'];

                continue;
            }

            if (User::where('email', $email)->exists()) {
                $skippedExistingUser++;

                continue;
            }

            if (UserAccountRequest::where('source', 'corehr')->where('external_ref', $externalRef)->exists()) {
                $alreadyReceived++;

                continue;
            }

            try {
                UserAccountRequest::firstOrCreate(
                    ['source' => 'corehr', 'external_ref' => $externalRef],
                    [
                        'name' => $name,
                        'email' => $email,
                        'emp_id' => mb_substr($employeeId, 0, 50),
                        'department' => trim((string) ($employee['department'] ?? '')) ?: 'General',
                        'suggested_role' => null,
                        'payload' => $employee,
                    ],
                );
                $created++;
            } catch (UniqueConstraintViolationException) {
                // Concurrent push raced past the existence check; the unique
                // index (source, external_ref) decided.
                $alreadyReceived++;
            }
        }

        AuditLogger::log(
            "HR1 employee sync: {$created} request(s) created, {$alreadyReceived} already received, {$skippedExistingUser} already a user, ".count($rejected).' rejected',
            'Administration',
            [
                'created' => $created,
                'already_received' => $alreadyReceived,
                'skipped_existing_user' => $skippedExistingUser,
                'rejected' => count($rejected),
                'employees' => count($validated['data']),
            ],
            'Info', 'Success', null
        );

        return response()->json([
            'ok' => true,
            'received' => count($validated['data']),
            'created' => $created,
            'already_received' => $alreadyReceived,
            'skipped_existing_user' => $skippedExistingUser,
            'rejected' => $rejected,
        ], 200);
    }

    /**
     * 'USR-2' -> 'HR1-2' so a push deduplicates against the read-only DB
     * import, which keys requests on 'HR1-<hr1 user id>'. Falls back to the
     * verbatim id when there is no numeric part.
     */
    private function externalRef(string $employeeId): string
    {
        $digits = preg_replace('/\D+/', '', $employeeId) ?? '';

        return $digits !== '' ? 'HR1-'.(int) $digits : 'HR1-'.$employeeId;
    }
}
