<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserAccountRequest;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * HR1 (Core HR) → HIMS account sync.
 *
 * HR1 cannot be changed (it is the other team's system), so instead of a
 * push, HIMS reads HR1's database READ-ONLY and imports every account it
 * has not seen before as a pending request (source = 'corehr'). A human
 * administrator then approves each import on Users & Roles exactly as with
 * any other pending request.
 *
 * Mapping (from the HR1 schema, see HR SYSTEM/database/schema.sql):
 *   users    (id, name, email, role, is_active, created_at)
 *   employees(employee_code, email, department, position, status)
 *
 *   • external_ref = 'HR1-<hr1 user id>'  — stable, unique per source
 *   • emp_id       = employees.employee_code when a profile exists, else 'HR1-<id>'
 *   • department   = employees.department, else 'General'
 *   • payload      = HR1 snapshot kept verbatim on the request row
 *
 * Idempotent by construction: (source, external_ref) is unique in
 * user_account_requests, and candidates whose email already exists in
 * HIMS are never imported.
 */
class Hr1AccountImportService
{
    /**
     * @param  object|null  $actor  the admin who triggered the sync (web button); null from CLI
     * @return array{
     *     imported: int,
     *     skipped_existing: int,
     *     candidates: list<array{hr1_user_id:int, name:string, email:string, role:string, employee_code:?string, department:string}>
     * }
     */
    public function import(bool $dryRun = false, ?object $actor = null): array
    {
        $connection = (string) config('corehr.sync.connection', 'hr1');
        $roles = (array) config('corehr.sync.roles', []);

        try {
            $candidates = DB::connection($connection)
                ->table('users as u')
                ->leftJoin('employees as e', DB::raw('LOWER(e.email)'), '=', DB::raw('LOWER(u.email)'))
                ->where('u.is_active', 1)
                ->whereIn('u.role', $roles)
                ->select([
                    'u.id AS hr1_user_id',
                    'u.name',
                    'u.email',
                    'u.role',
                    'u.created_at AS hr1_created_at',
                    'e.employee_code',
                    'e.department',
                    'e.position',
                ])
                ->orderBy('u.id')
                ->get();
        } catch (QueryException|\PDOException $e) {
            throw new Hr1SyncException(
                'Cannot read the HR1 database — check HR1_DB_* in .env '.
                '(host, database, credentials, network) and that HR1 tables exist: '.$e->getMessage(),
                previous: $e
            );
        }

        $imported = 0;
        $skippedExisting = 0;
        $unsortable = 0;
        $mapped = [];

        foreach ($candidates as $candidate) {
            $name = trim(preg_replace('/\s+/', ' ', (string) $candidate->name));
            $email = strtolower(trim((string) $candidate->email));
            if ($name === '' || $email === '' || ! str_contains($email, '@')) {
                $unsortable++;

                continue;
            }

            $externalRef = 'HR1-'.$candidate->hr1_user_id;
            $empId = trim((string) ($candidate->employee_code ?? '')) ?: $externalRef;
            $department = trim((string) ($candidate->department ?? '')) ?: 'General';

            $alreadyRequested = UserAccountRequest::where('source', 'corehr')
                ->where('external_ref', $externalRef)
                ->exists();
            $alreadyUser = User::where('email', $email)->exists();

            if ($alreadyRequested || $alreadyUser) {
                $skippedExisting++;

                continue;
            }

            $row = [
                'hr1_user_id' => (int) $candidate->hr1_user_id,
                'name' => $name,
                'email' => $email,
                'hr1_role' => $candidate->role,
                'emp_id' => $empId,
                'department' => $department,
                'suggested_role' => null,
                'source' => 'corehr',
                'external_ref' => $externalRef,
            ];
            $mapped[] = $row;

            if ($dryRun) {
                continue;
            }

            UserAccountRequest::firstOrCreate(
                ['source' => 'corehr', 'external_ref' => $externalRef],
                [
                    'name' => $name,
                    'email' => $email,
                    'emp_id' => $empId,
                    'department' => $department,
                    'suggested_role' => null,
                    'payload' => [
                        'hr1_user_id' => (int) $candidate->hr1_user_id,
                        'hr1_role' => $candidate->role,
                        'employee_code' => $candidate->employee_code,
                        'department' => $candidate->department,
                        'position' => $candidate->position,
                        'is_active' => true,
                        'hr1_created_at' => (string) ($candidate->hr1_created_at ?? ''),
                    ],
                ],
            );
            $imported++;
        }

        if (! $dryRun && ($imported > 0 || $unsortable > 0)) {
            AuditLogger::log(
                "HR1 sync: imported {$imported} new account request(s)",
                'Administration',
                ['imported' => $imported, 'skipped_existing' => $skippedExisting, 'unsortable' => $unsortable],
                'Info', 'Success', $actor
            );
        }

        return [
            'imported' => $imported,
            'skipped_existing' => $skippedExisting,
            'unsortable' => $unsortable,
            'candidates' => $mapped,
        ];
    }
}
