<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\UserAccountRequest;
use App\Services\AuditLogger;
use App\Services\Hr3ApiException;
use App\Services\Hr3ApiService;
use App\Services\Hr3RoleMapper;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Push a HIMS account change to HR3 (Performance & Development).
 *
 * Dispatched AFTER the HIMS transaction commits: the account change is
 * never rolled back over the integration. Retries 5xx/transport with
 * backoff; 4xx is terminal (they rejected the payload; resending it is
 * pointless).
 *
 * Roles not in config('hr3.role_map') are HIMS-only and never leave this
 * job — having a HIMS account must never grant HR3 access. No password
 * is ever included in the payload; HR3 issues its own activation email
 * with a random temporary password (must_change_password).
 */
class PushUserToHr3 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int,int> */
    public array $backoff = [10, 60, 300];

    public int $timeout = 20;

    /** @param  string  $event  created|updated|status|archived */
    public function __construct(
        public int $userId,
        public string $event,
        public ?int $actorId = null,
        // Reserved for the phase-2 account-request queue (AR-... refs).
        public ?string $requestId = null,
        public ?string $reviewedByName = null,
    ) {}

    public function handle(Hr3ApiService $api, Hr3RoleMapper $mapper): void
    {
        if (! $api->enabled()) {
            AuditLogger::log(
                "HR3 sync disabled — skipped user #{$this->userId} ({$this->event})",
                'Administration', ['user_id' => $this->userId, 'event' => $this->event], 'Info', 'Success'
            );

            return;
        }

        $user = User::withTrashed()->find($this->userId);
        if (! $user) {
            AuditLogger::log(
                "HR3 sync skipped — user #{$this->userId} no longer exists",
                'Administration', ['user_id' => $this->userId, 'event' => $this->event], 'Info', 'Failed'
            );

            return;
        }

        // Monitor-only records (pulled HR3 accounts, phase 1) are control
        // mirrors: HIMS never authenticates them, but a HIMS administrator
        // controls the HR3 login itself. Lock/Unlock/Archive/Restore here
        // PATCH only {status} to HR3 (inactive disables the HR3 login,
        // active restores it). Identity events are not echoed back — HR3
        // is the source of truth for the account's fields.
        if ($user->hr3_monitor_only) {
            if (! in_array($this->event, ['status', 'archived', 'restored'], true)) {
                AuditLogger::log(
                    "HR3 sync skipped — monitor-only account ({$user->name})",
                    'Administration',
                    ['user_id' => $user->id, 'event' => $this->event, 'hr3_monitor_only' => true],
                    'Info', 'Success'
                );

                return;
            }

            if ($user->hr3_user_id === null) {
                AuditLogger::log(
                    "HR3 sync skipped — monitor-only account has no HR3 id ({$user->name})",
                    'Administration',
                    ['user_id' => $user->id, 'event' => $this->event, 'hr3_monitor_only' => true],
                    'Warning', 'Failed'
                );

                return;
            }

            if (! $api->configured()) {
                AuditLogger::log(
                    "HR3 sync not configured — skipped {$user->name}",
                    'Administration',
                    ['user_id' => $user->id, 'event' => $this->event, 'error' => 'HR3_BASE_URL / HR3_API_KEY are empty'],
                    'Warning', 'Failed'
                );

                return;
            }

            $state = $this->activityState($user);

            try {
                $api->updateUser((string) $user->hr3_user_id, $state);
            } catch (Hr3ApiException $e) {
                if (! $e->terminal) {
                    throw $e; // transient — let the queue retry.
                }

                AuditLogger::log(
                    "HR3 rejected lock-state sync for {$user->name} ({$user->emp_id}): ".$e->getMessage(),
                    'Administration',
                    [
                        'user_id' => $user->id,
                        'event' => $this->event,
                        'hr3_status' => $state['status'],
                        'http_status' => $e->status,
                        'error' => $e->getMessage(),
                    ],
                    'Warning', 'Failed'
                );

                return;
            }

            AuditLogger::log(
                "Synced HR3 lock state for {$user->name} ({$user->emp_id}): {$state['status']}",
                'Administration',
                [
                    'user_id' => $user->id,
                    'event' => $this->event,
                    'hr3_status' => $state['status'],
                    'hr3_monitor_only' => true,
                    'actor_id' => $this->actorId,
                ],
                'Info', 'Success'
            );

            return;
        }

        // Origin validation (mirror of PushUserToSupplyChain): accounts
        // converted from a Supply Chain request belong to LOG1 only and
        // must never be provisioned into HR3. Manual creations have no
        // origin request and still sync both ways per the role maps.
        $isSupplyChainOrigin = UserAccountRequest::where('converted_user_id', $user->id)
            ->where('source', 'supplychain')
            ->exists();
        if ($isSupplyChainOrigin) {
            AuditLogger::log(
                "HR3 sync skipped — Supply Chain-origin account ({$user->name})",
                'Administration',
                ['user_id' => $user->id, 'event' => $this->event, 'source' => 'supplychain', 'supplychain_user_id' => $user->supplychain_user_id],
                'Info', 'Success'
            );

            return;
        }

        // Origin validation (mirror): Fleet (LOG2)-origin accounts belong
        // to LOG2 only and must never be provisioned into HR3.
        $isFleetOrigin = UserAccountRequest::where('converted_user_id', $user->id)
            ->where('source', 'fleet')
            ->exists();
        if ($isFleetOrigin) {
            AuditLogger::log(
                "HR3 sync skipped — Fleet-origin account ({$user->name})",
                'Administration',
                ['user_id' => $user->id, 'event' => $this->event, 'source' => 'fleet', 'fleet_user_id' => $user->fleet_user_id],
                'Info', 'Success'
            );

            return;
        }

        $hr3Role = $mapper->forHimsRole($user->role);
        if ($hr3Role === null) {
            AuditLogger::log(
                "HR3 sync skipped — role {$user->role} has no HR3 mapping ({$user->name})",
                'Administration', ['user_id' => $user->id, 'role' => $user->role], 'Info', 'Success'
            );

            return;
        }

        if (! $api->configured()) {
            AuditLogger::log(
                "HR3 sync not configured — skipped {$user->name}",
                'Administration',
                ['user_id' => $user->id, 'event' => $this->event, 'error' => 'HR3_BASE_URL / HR3_API_KEY are empty'],
                'Warning', 'Failed'
            );

            return;
        }

        // The HR3 contract. `sas_user_id` is our stable, unique id;
        // HR3's POST is idempotent on it (200 existing / 201 new), so
        // retries never duplicate. `employee_id` is optional; a single
        // `name` field is accepted. No password, no extra keys.
        $sasUserId = (string) config('hr3.sas_id_prefix', 'HIMS-').$user->id;
        $department = $this->clip((string) ($user->department ?? ''), 100);
        if ($department === '') {
            $department = 'General'; // their `department` is required
        }

        $payload = [
            'sas_user_id' => $sasUserId,
            'email' => $user->email,
            'name' => $user->name,
            'department' => $department,
            'role' => $hr3Role,
        ];

        if ($user->emp_id !== null && $user->emp_id !== '') {
            $payload['employee_id'] = $this->clip((string) $user->emp_id, 50);
        }

        try {
            if ($user->hr3_user_id !== null) {
                // HR3 confirmed: PATCH with `status` only — no `active`
                // boolean. "inactive" disables login (is_active=false);
                // "active" re-enables and clears any lockout counter.
                $patch = $payload + $this->activityState($user);
                $api->updateUser((string) $user->hr3_user_id, $patch);
                $action = "Updated {$user->name} ({$user->emp_id}) in HR3 (HR3 role: {$hr3Role})";
            } else {
                $create = $payload + ['send_activation_email' => (bool) config('hr3.send_activation_email', true)];
                if ($this->requestId !== null && $this->requestId !== '') {
                    $create['request_id'] = $this->requestId;
                }
                if ($this->reviewedByName !== null && $this->reviewedByName !== '') {
                    $create['reviewed_by_name'] = $this->reviewedByName;
                }
                $result = $api->createUser($create);
                // HR3 returns the id at top-level external_id (and id /
                // data.external_id); accept any of them.
                $externalId = $result['external_id']
                    ?? ($result['data']['external_id'] ?? null)
                    ?? ($result['id'] ?? null)
                    ?? ($result['data']['id'] ?? null);
                $storeId = $externalId !== null ? (string) $externalId : $sasUserId;
                // saveQuietly so this bookkeeping write never self-audits.
                $user->forceFill(['hr3_user_id' => $storeId])->saveQuietly();
                $action = "Pushed {$user->name} ({$user->emp_id}) to HR3 (HR3 role: {$hr3Role})";
            }
        } catch (Hr3ApiException $e) {
            if (! $e->terminal) {
                throw $e; // transient — let the queue retry.
            }

            AuditLogger::log(
                "HR3 rejected {$user->name} ({$user->emp_id}): ".$e->getMessage(),
                'Administration',
                [
                    'user_id' => $user->id,
                    'event' => $this->event,
                    'http_status' => $e->status,
                    'error' => $e->getMessage(),
                ],
                'Warning', 'Failed'
            );

            return;
        }

        AuditLogger::log(
            $action,
            'Administration',
            ['user_id' => $user->id, 'event' => $this->event, 'hr3_role' => $hr3Role, 'actor_id' => $this->actorId],
            'Info', 'Success'
        );
    }

    /** Terminal failure — attempts exhausted; the human recovery path is audited. */
    public function failed(?Throwable $e): void
    {
        AuditLogger::log(
            "HR3 sync FAILED for user #{$this->userId} — re-push with: php artisan hr3:repush {$this->userId}",
            'Administration',
            ['user_id' => $this->userId, 'event' => $this->event, 'error' => $e?->getMessage()],
            'Critical', 'Failed'
        );
    }

    /** @return array{status: string} */
    private function activityState(User $user): array
    {
        $active = ! $user->trashed() && $user->status === 'Active';

        return ['status' => $active ? 'active' : 'inactive'];
    }

    private function clip(string $value, int $max): string
    {
        return mb_substr($value, 0, $max);
    }
}
