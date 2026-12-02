<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserAccountRequest;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Inbound leg: pull the Supply Chain (LOG1) staff roster into HIMS's pending
 * account-request queue. Nothing here creates or updates a real user — a
 * System Administrator reviews each row on Users & Roles and creates the
 * account there, exactly like SPRS / IBMS / Core HR requests.
 *
 * Idempotent on (source='supplychain', external_ref='SUPPLY-<LOG1 id>') and
 * on an existing HIMS email, so re-runs are safe.
 */
class SupplyChainUserImportService
{
    public function __construct(
        private readonly SupplyChainApiService $api,
        private readonly SupplyChainRoleMapper $mapper,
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

            if (User::where('email', $email)->exists()) {
                $stats['skipped_existing']++;

                continue;
            }

            $externalRef = 'SUPPLY-'.$externalId;
            if (UserAccountRequest::where('source', 'supplychain')->where('external_ref', $externalRef)->exists()) {
                $stats['skipped_existing']++;

                continue;
            }

            $candidate = [
                'external_ref' => $externalRef,
                'name' => $name,
                'email' => $email,
                'emp_id' => mb_substr(
                    trim((string) ($row['emp_id'] ?? $row['employeeId'] ?? $row['employee_code'] ?? $externalId)),
                    0, 50
                ),
                'department' => trim((string) ($row['department'] ?? '')) ?: 'General',
                'suggested_role' => $this->mapper->forLog1Role($row['role'] ?? null),
                'payload' => $row,
            ];

            if ($dryRun) {
                $stats['candidates'][] = $candidate;

                continue;
            }

            try {
                UserAccountRequest::firstOrCreate(
                    ['source' => 'supplychain', 'external_ref' => $externalRef],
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
                "Supply Chain (LOG1) sync: imported {$stats['imported']} new account request(s)",
                'Administration',
                [
                    'imported' => $stats['imported'],
                    'skipped_existing' => $stats['skipped_existing'],
                    'skipped_inactive' => $stats['skipped_inactive'],
                    'rejected' => $stats['rejected'],
                    'source' => 'supplychain',
                ],
                'Info', 'Success', $actor
            );
        }

        return $stats;
    }
}
