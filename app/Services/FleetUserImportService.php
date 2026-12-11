<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserAccountRequest;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Inbound leg: pull the Fleet Management (LOG2) staff roster into HIMS's pending
 * account-request queue. Nothing here creates or updates a real user — a
 * System Administrator reviews each row on Users & Roles and creates the
 * account there, exactly like SPRS / IBMS / Core HR requests.
 *
 * Idempotent on (source='fleet', external_ref='FLEET-<LOG2 id>') and
 * on an existing HIMS email, so re-runs are safe.
 */
class FleetUserImportService
{
    public function __construct(
        private readonly FleetApiService $api,
        private readonly FleetRoleMapper $mapper,
    ) {}

    /**
     * @return array{imported:int,skipped_existing:int,skipped_inactive:int,rejected:int,candidates:array<int,array<string,mixed>>}
     */
    public function import(bool $dryRun, ?User $actor = null): array
    {
        $stats = [
            'imported' => 0,
            'skipped_existing' => 0,
            'skipped_inactive' => 0,
            'rejected' => 0,
            'candidates' => [],
        ];

        $rows = $this->api->fetchUsers();

        foreach ($rows as $row) {
            $externalId = trim((string) ($row['id'] ?? $row['userId'] ?? ''));
            if ($externalId === '') {
                $stats['rejected']++;

                continue;
            }

            $status = strtolower(trim((string) ($row['status'] ?? 'active')));
            if ($status !== '' && $status !== 'active') {
                $stats['skipped_inactive']++;

                continue;
            }

            $name = trim(preg_replace('/\s+/', ' ', trim(implode(' ', array_filter([
                trim((string) ($row['name'] ?? '')),
                trim((string) ($row['firstName'] ?? '')),
                trim((string) ($row['lastName'] ?? '')),
            ]))) ?? ''));
            $email = strtolower(trim((string) ($row['email'] ?? '')));

            if ($name === '' || $email === '') {
                $stats['rejected']++;

                continue;
            }

            $empId = mb_substr(
                trim((string) ($row['emp_id'] ?? $row['employeeId'] ?? $row['employee_code'] ?? $externalId)),
                0, 50
            );

            if (User::where('email', $email)->exists()) {
                $stats['skipped_existing']++;

                continue;
            }

            // Reconciliation: never let a roster row collide with an
            // existing HIMS identity or with an already-pending request
            // for the same person (from any source / queue). Without these
            // checks the same person could be queued twice and conversion
            // would fail — or link the wrong fleet identity.
            if ($empId !== '' && User::where('emp_id', $empId)->exists()) {
                $stats['skipped_existing']++;

                continue;
            }

            if (UserAccountRequest::where('email', $email)
                ->where('status', UserAccountRequest::STATUS_PENDING)
                ->exists()) {
                $stats['skipped_existing']++;

                continue;
            }

            $externalRef = 'FLEET-'.$externalId;
            if (UserAccountRequest::where('source', 'fleet')->where('external_ref', $externalRef)->exists()) {
                $stats['skipped_existing']++;

                continue;
            }

            $candidate = [
                'external_ref' => $externalRef,
                'name' => $name,
                'email' => $email,
                'emp_id' => $empId,
                'department' => trim((string) ($row['department'] ?? '')) ?: 'Fleet Operations',
                'suggested_role' => $this->mapper->forFleetRole($row['role'] ?? null),
                'payload' => $row,
            ];

            if ($dryRun) {
                $stats['candidates'][] = $candidate;

                continue;
            }

            try {
                UserAccountRequest::firstOrCreate(
                    ['source' => 'fleet', 'external_ref' => $externalRef],
                    $candidate
                );
                $stats['imported']++;
            } catch (UniqueConstraintViolationException) {
                // A concurrent pull won the race on the unique index.
                $stats['skipped_existing']++;
            }
        }

        if (! $dryRun) {
            AuditLogger::log(
                "Fleet Management (LOG2) sync: imported {$stats['imported']} new account request(s)",
                'Administration',
                [
                    'imported' => $stats['imported'],
                    'skipped_existing' => $stats['skipped_existing'],
                    'skipped_inactive' => $stats['skipped_inactive'],
                    'rejected' => $stats['rejected'],
                    'source' => 'fleet',
                ],
                'Info', 'Success', $actor
            );
        }

        return $stats;
    }

    /**
     * Pull LOG2's account-creation queue (GET /account-requests) into the
     * pending queue. Same review flow; nothing is auto-created. Rejecting
     * happens via the partner reject endpoint.
     *
     * @return array{imported:int,skipped_existing:int,rejected:int,candidates:array<int,array<string,mixed>>}
     */
    public function importAccountRequests(bool $dryRun, ?User $actor = null, string $status = 'pending'): array
    {
        $stats = ['imported' => 0, 'skipped_existing' => 0, 'rejected' => 0, 'candidates' => []];
        $rows = $this->api->fetchAccountRequests($status);

        foreach ($rows as $row) {
            // `status=pending` is requested, but skip anything not pending
            // when `status=all` is used. "Pending Admin Sync" counts as pending.
            $reqStatus = strtolower(trim((string) ($row['status'] ?? 'pending')));
            if ($reqStatus !== '' && ! str_contains($reqStatus, 'pending')) {
                $stats['skipped_existing']++;

                continue;
            }

            $requestNumber = trim((string) ($row['request_number'] ?? $row['requestNumber'] ?? $row['request_id'] ?? $row['id'] ?? ''));
            if ($requestNumber === '') {
                $stats['rejected']++;

                continue;
            }

            $name = trim(preg_replace('/\s+/', ' ', trim(implode(' ', array_filter([
                trim((string) ($row['name'] ?? '')),
                trim((string) ($row['firstName'] ?? $row['first_name'] ?? '')),
                trim((string) ($row['lastName'] ?? $row['surname'] ?? $row['last_name'] ?? '')),
            ]))) ?? ''));
            $email = strtolower(trim((string) ($row['email'] ?? '')));
            if ($name === '' || $email === '') {
                $stats['rejected']++;

                continue;
            }

            // LOG2 queue may not provide a hospital emp id; synthesize a
            // unique placeholder so the admin can keep or replace it.
            $empId = trim((string) ($row['employee_id'] ?? $row['employeeId'] ?? $row['emp_id'] ?? ''));
            $empId = $empId !== '' ? $empId : 'LOG2-'.$requestNumber;

            $externalRef = str_starts_with($requestNumber, 'AR-') ? $requestNumber : 'AR-'.$requestNumber;

            // Same reconciliation as the roster pull: no duplicate pending
            // request for a person who is already queued (e.g. from the
            // roster), and no queue entry whose email/emp_id already
            // belongs to a HIMS user.
            if (User::where('email', $email)->exists()
                || User::where('emp_id', mb_substr($empId, 0, 50))->exists()
                || UserAccountRequest::where('email', $email)
                    ->where('status', UserAccountRequest::STATUS_PENDING)
                    ->exists()
                || UserAccountRequest::where('source', 'fleet')->where('external_ref', $externalRef)->exists()) {
                $stats['skipped_existing']++;

                continue;
            }

            // Advisory suggested HIMS role only. Fleet roles with no HIMS
            // equivalent (dispatcher, driver, maintenance) suggest nothing —
            // the administrator picks a HIMS role in Review & Create, and
            // the originally requested fleet role is adopted in the outbound
            // payload instead (see FleetRoleMapper::requestedFleetRole()).
            $role = (string) ($row['role'] ?? $row['suggested_role'] ?? '');
            $candidate = [
                'external_ref' => $externalRef,
                'name' => $name,
                'email' => $email,
                'emp_id' => mb_substr($empId, 0, 50),
                'department' => trim((string) ($row['department'] ?? '')) ?: 'Fleet Operations',
                'suggested_role' => $this->mapper->forFleetRole($role),
                'payload' => $row,
            ];

            if ($dryRun) {
                $stats['candidates'][] = $candidate;

                continue;
            }

            try {
                UserAccountRequest::firstOrCreate(
                    ['source' => 'fleet', 'external_ref' => $externalRef],
                    $candidate
                );
                $stats['imported']++;
            } catch (UniqueConstraintViolationException) {
                $stats['skipped_existing']++;
            }
        }

        if (! $dryRun) {
            AuditLogger::log(
                "Fleet Management (LOG2) account-request sync: imported {$stats['imported']} pending request(s)",
                'Administration',
                [
                    'imported' => $stats['imported'],
                    'skipped_existing' => $stats['skipped_existing'],
                    'rejected' => $stats['rejected'],
                    'source' => 'fleet',
                ],
                'Info', 'Success', $actor
            );
        }

        return $stats;
    }
}
