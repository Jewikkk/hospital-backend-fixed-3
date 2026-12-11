<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\UserAccountRequest;
use App\Services\AuditLogger;
use App\Services\SupplyChainApiException;
use App\Services\SupplyChainApiService;
use App\Services\SupplyChainRoleMapper;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use Throwable;

/**
 * Push a HIMS account change to Supply Chain (LOG1).
 *
 * Dispatched AFTER the HIMS transaction commits: the account change is never
 * rolled back over the integration. Retries 5xx/transport with backoff; 4xx
 * is terminal (they rejected the payload; resending it is pointless).
 *
 * Roles not in config('supplychain.role_map') are HIMS-only and never leave
 * this job — a clinician cannot gain supply-chain access by having an
 * account here. No password is ever included in the payload. Accounts that
 * originated from HR3 (monitor-only or converted from an HR3 request) are
 * likewise skipped: an HR3 account must never be provisioned into LOG1
 * just because `System Administrator` maps in both role maps.
 */
class PushUserToSupplyChain implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int,int> */
    public array $backoff = [10, 60, 300];

    public int $timeout = 20;

    /** @param string $event created|updated|status|archived */
    public function __construct(
        public int $userId,
        public string $event,
        public ?int $actorId = null,
        // LOG1 queued request being provisioned, e.g. AR-20261204-0001.
        public ?string $requestId = null,
        public ?string $reviewedByName = null,
    ) {}

    public function handle(SupplyChainApiService $api, SupplyChainRoleMapper $mapper): void
    {
        if (! $api->enabled()) {
            AuditLogger::log(
                "Supply Chain sync disabled — skipped user #{$this->userId} ({$this->event})",
                'Administration', ['user_id' => $this->userId, 'event' => $this->event], 'Info', 'Success'
            );

            return;
        }

        $user = User::withTrashed()->find($this->userId);
        if (! $user) {
            AuditLogger::log(
                "Supply Chain sync skipped — user #{$this->userId} no longer exists",
                'Administration', ['user_id' => $this->userId, 'event' => $this->event], 'Info', 'Failed'
            );

            return;
        }

        // Origin validation: HR3-origin accounts (monitor-only, or
        // converted from an `hr3` partner request) belong to HR3 only.
        // Without this, `System Administrator` mapping in both role maps
        // would silently provision the HR3 admin into Supply Chain.
        $isHr3Origin = $user->hr3_monitor_only
            || UserAccountRequest::where('converted_user_id', $user->id)
                ->where('source', 'hr3')
                ->exists();
        if ($isHr3Origin) {
            AuditLogger::log(
                "Supply Chain sync skipped — HR3-origin account ({$user->name})",
                'Administration',
                ['user_id' => $user->id, 'event' => $this->event, 'source' => 'hr3', 'hr3_user_id' => $user->hr3_user_id],
                'Info', 'Success'
            );

            return;
        }

        // Origin validation (mirror): Fleet (LOG2)-origin accounts belong
        // to LOG2 only and must never be provisioned into LOG1.
        $isFleetOrigin = UserAccountRequest::where('converted_user_id', $user->id)
            ->where('source', 'fleet')
            ->exists();
        if ($isFleetOrigin) {
            AuditLogger::log(
                "Supply Chain sync skipped — Fleet-origin account ({$user->name})",
                'Administration',
                ['user_id' => $user->id, 'event' => $this->event, 'source' => 'fleet', 'fleet_user_id' => $user->fleet_user_id],
                'Info', 'Success'
            );

            return;
        }

        $log1Role = $mapper->forHimsRole($user->role);
        if ($log1Role === null) {
            AuditLogger::log(
                "Supply Chain sync skipped — role {$user->role} has no LOG1 mapping ({$user->name})",
                'Administration', ['user_id' => $user->id, 'role' => $user->role], 'Info', 'Success'
            );

            return;
        }

        if (! $api->configured()) {
            AuditLogger::log(
                "Supply Chain sync not configured — skipped {$user->name}",
                'Administration',
                ['user_id' => $user->id, 'event' => $this->event, 'error' => 'SUPPLYCHAIN_BASE_URL / SUPPLYCHAIN_API_KEY are empty'],
                'Warning', 'Failed'
            );

            return;
        }

        // The Supply Chain (LOG1) contract. `sas_user_id` is our stable,
        // unique id; `employee_id` is optional (LOG1 generates EMP-XXXX when
        // absent); a single `name` field is accepted. No password, no extra
        // keys. `status`/`active` are added below for updates/deactivation.
        $sasUserId = (string) config('supplychain.sas_id_prefix', 'HIMS-').$user->id;
        $department = $this->clip((string) ($user->department ?? ''), 100);
        if ($department === '') {
            $department = 'General'; // their `department` is required
        }

        $payload = [
            'sas_user_id' => $sasUserId,
            'email' => $user->email,
            'name' => $user->name,
            'department' => $department,
            'role' => $log1Role,
        ];

        if ($user->emp_id !== null && $user->emp_id !== '') {
            $payload['employee_id'] = $this->clip((string) $user->emp_id, 50);
        }

        try {
            if ($user->supplychain_user_id !== null) {
                $patch = $payload + $this->activityState($user);
                $api->updateUser((string) $user->supplychain_user_id, $patch);
                $action = "Updated {$user->name} ({$user->emp_id}) in Supply Chain (LOG1 role: {$log1Role})";
            } else {
                $create = $payload + ['send_activation_email' => (bool) config('supplychain.send_activation_email', true)];
                if ($this->requestId !== null && $this->requestId !== '') {
                    $create['request_id'] = $this->requestId;
                }
                if ($this->reviewedByName !== null && $this->reviewedByName !== '') {
                    $create['reviewed_by_name'] = $this->reviewedByName;
                }
                $result = $api->createUser($create);
                $externalId = $result['external_id'] ?? ($result['data']['external_id'] ?? null);
                $storeId = $externalId !== null ? (string) $externalId : $sasUserId;
                // saveQuietly so this bookkeeping write never self-audits.
                $user->forceFill(['supplychain_user_id' => $storeId])->saveQuietly();
                $action = "Pushed {$user->name} ({$user->emp_id}) to Supply Chain (LOG1 role: {$log1Role})";
            }
        } catch (SupplyChainApiException $e) {
            if (! $e->terminal) {
                throw $e; // transient — let the queue retry.
            }

            AuditLogger::log(
                "Supply Chain rejected {$user->name} ({$user->emp_id}): ".$e->getMessage(),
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
            ['user_id' => $user->id, 'event' => $this->event, 'log1_role' => $log1Role, 'actor_id' => $this->actorId],
            'Info', 'Success'
        );
    }

    /** Terminal failure — attempts exhausted; the human recovery path is audited. */
    public function failed(?Throwable $e): void
    {
        AuditLogger::log(
            "Supply Chain sync FAILED for user #{$this->userId} — re-push with: php artisan supplychain:repush {$this->userId}",
            'Administration',
            ['user_id' => $this->userId, 'event' => $this->event, 'error' => $e?->getMessage()],
            'Critical', 'Failed'
        );
    }

    /** @return array{status: string, active: bool} */
    private function activityState(User $user): array
    {
        $active = ! $user->trashed() && $user->status === 'Active';

        return ['status' => $active ? 'active' : 'inactive', 'active' => $active];
    }

    private function clip(string $value, int $max): string
    {
        return Str::limit($value, $max, '');
    }
}
