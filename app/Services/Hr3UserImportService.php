<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserAccountRequest;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Inbound leg: pull HR3 accounts into HIMS's pending account-request
 * queue. Nothing here creates or updates a real user — a System
 * Administrator reviews each row on Users & Roles and creates the
 * account there, exactly like SPRS / IBMS / Core HR / LOG1 requests.
 *
 * Phase 1 scope (config/hr3.php): only role `administrator`, and only the
 * account whose email matches HR3_SYNC_ONLY_EMAIL when that env is set.
 *
 * Idempotent on (source='hr3', external_ref='HR3-<HR3 id>') and on an
 * existing HIMS email, so the 5-minute scheduled pull is safe to re-run.
 */
class Hr3UserImportService
{
    public function __construct(
        private readonly Hr3ApiService $api,
        private readonly Hr3RoleMapper $mapper,
    ) {}

    /**
     * @return array{imported:int,skipped_existing:int,skipped_inactive:int,skipped_scope:int,rejected:int,candidates:array<int,array<string,mixed>>}
     */
    public function import(bool $dryRun, ?User $actor = null): array
    {
        $stats = [
            'imported' => 0,
            'skipped_existing' => 0,
            'skipped_inactive' => 0,
            'skipped_scope' => 0,
            'rejected' => 0,
            'candidates' => [],
        ];

        $onlyEmail = strtolower(trim((string) config('hr3.sync_only_email', '')));

        $rows = $this->api->fetchUsers();

        foreach ($rows as $row) {
            $externalId = trim((string) ($row['external_id'] ?? $row['id'] ?? $row['userId'] ?? ''));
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

            // Phase 1 scope — role must map into HIMS, and when a
            // whitelist email is configured only that one HR3 account
            // is imported. Everything else is counted, never imported.
            $suggestedRole = $this->mapper->forHr3Role($row['role'] ?? null);
            if ($suggestedRole === null || ($onlyEmail !== '' && $email !== $onlyEmail)) {
                $stats['skipped_scope']++;

                continue;
            }

            if (User::where('email', $email)->exists()) {
                $stats['skipped_existing']++;

                continue;
            }

            $externalRef = 'HR3-'.$externalId;
            if (UserAccountRequest::where('source', 'hr3')->where('external_ref', $externalRef)->exists()) {
                $stats['skipped_existing']++;

                continue;
            }

            $candidate = [
                'external_ref' => $externalRef,
                'name' => $name,
                'email' => $email,
                'emp_id' => mb_substr(
                    trim((string) ($row['employee_id'] ?? $row['emp_id'] ?? $row['employee_code'] ?? $externalId)),
                    0, 50
                ),
                'department' => trim((string) ($row['department'] ?? '')) ?: 'General',
                'suggested_role' => $suggestedRole,
                'payload' => $row,
            ];

            if ($dryRun) {
                $stats['candidates'][] = $candidate;

                continue;
            }

            try {
                UserAccountRequest::firstOrCreate(
                    ['source' => 'hr3', 'external_ref' => $externalRef],
                    $candidate
                );
                $stats['imported']++;
            } catch (UniqueConstraintViolationException) {
                // A concurrent pull won the race on the unique index.
                $stats['skipped_existing']++;
            }
        }

        // The scheduler pulls every 5 minutes, so only audit runs that
        // actually imported something — a 0-import tick is not news.
        if (! $dryRun && $stats['imported'] > 0) {
            AuditLogger::log(
                "HR3 sync: imported {$stats['imported']} new account request(s)",
                'Administration',
                [
                    'imported' => $stats['imported'],
                    'skipped_existing' => $stats['skipped_existing'],
                    'skipped_inactive' => $stats['skipped_inactive'],
                    'skipped_scope' => $stats['skipped_scope'],
                    'rejected' => $stats['rejected'],
                    'source' => 'hr3',
                ],
                'Info', 'Success', $actor
            );
        }

        return $stats;
    }
}
