<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\UserAccountRequest;
use App\Services\AuditLogger;
use App\Services\FleetApiException;
use App\Services\FleetApiService;
use App\Services\FleetRoleMapper;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;
use Throwable;

/**
 * Push a HIMS account change to Fleet Management (LOG2).
 *
 * Dispatched AFTER the HIMS transaction commits: the account change is never
 * rolled back over the integration. Retries 5xx/transport with backoff; 4xx
 * is terminal (they rejected the payload; resending it is pointless).
 *
 * Roles not in config('fleet.role_map') are HIMS-only for manually created
 * accounts and never leave this job — a clinician cannot gain fleet access
 * by having an account here. The one exception is a fleet-origin account:
 * it adopts the fleet role originally requested in its account request
 * (allowlist-guarded; see FleetRoleMapper::requestedFleetRole()), whatever
 * HIMS role the administrator picked. No password is ever included in the
 * payload — LOG2 sends its own activation email. Accounts that originated
 * from HR3 or Supply Chain (LOG1) are likewise skipped: a partner account
 * must never be provisioned into LOG2 just because `System Administrator`
 * maps in several role maps.
 *
 * LOG2-confirmed initial restrictions: new-account provisioning requires a
 * Fleet-origin account request and is enabled only for
 * config('fleet.provisioning_roles'); lifecycle events (status/archived/
 * restored) never reach the API — only controlled profile PATCHes for
 * explicitly linked accounts do.
 */
class PushUserToFleet implements ShouldQueue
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
        // LOG2 queued request being provisioned, e.g. AR-20261204-0001.
        public ?string $requestId = null,
        public ?string $reviewedByName = null,
    ) {}

    public function handle(FleetApiService $api, FleetRoleMapper $mapper): void
    {
        if (! $api->enabled()) {
            AuditLogger::log(
                "Fleet Management sync disabled — skipped user #{$this->userId} ({$this->event})",
                'Administration', ['user_id' => $this->userId, 'event' => $this->event], 'Info', 'Success'
            );

            return;
        }

        $user = User::withTrashed()->find($this->userId);
        if (! $user) {
            AuditLogger::log(
                "Fleet Management sync skipped — user #{$this->userId} no longer exists",
                'Administration', ['user_id' => $this->userId, 'event' => $this->event], 'Info', 'Failed'
            );

            return;
        }

        // Origin validation: HR3-origin accounts (monitor-only, or
        // converted from an `hr3` partner request) belong to HR3 only, and
        // Supply Chain-origin accounts belong to LOG1 only. Without this,
        // `System Administrator` mapping in several role maps would
        // silently provision a partner admin into Fleet Management.
        $foreignOrigin = $user->hr3_monitor_only
            ? 'hr3'
            : UserAccountRequest::where('converted_user_id', $user->id)
                ->whereIn('source', ['hr3', 'supplychain'])
                ->value('source');
        if ($foreignOrigin !== null) {
            AuditLogger::log(
                "Fleet Management sync skipped — {$foreignOrigin}-origin account ({$user->name})",
                'Administration',
                ['user_id' => $user->id, 'event' => $this->event, 'source' => $foreignOrigin],
                'Info', 'Success'
            );

            return;
        }

        // Lifecycle deferral (LOG2 confirmed): locking/unlocking,
        // archiving and restoring are NOT supported on the LOG2 side yet.
        // HIMS must not trigger those operations — skip without any API
        // call. Only controlled profile updates for explicitly linked
        // accounts (PATCH with identity fields only) are supported today.
        if (in_array($this->event, ['status', 'archived', 'restored'], true)) {
            AuditLogger::log(
                "Fleet Management sync skipped — lifecycle event '{$this->event}' deferred by LOG2 ({$user->name})",
                'Administration', ['user_id' => $user->id, 'event' => $this->event], 'Info', 'Success'
            );

            return;
        }

        $isFleetOrigin = UserAccountRequest::where('converted_user_id', $user->id)
            ->where('source', 'fleet')
            ->exists();

        // Fleet-origin accounts adopt the fleet role originally requested
        // (e.g. `dispatcher`, which has no HIMS equivalent and must not
        // become a HIMS role); manually created accounts derive it from
        // the HIMS role map.
        $fleetRole = $mapper->requestedFleetRole($user) ?? $mapper->forHimsRole($user->role);
        if ($fleetRole === null) {
            AuditLogger::log(
                "Fleet Management sync skipped — role {$user->role} has no LOG2 mapping ({$user->name})",
                'Administration', ['user_id' => $user->id, 'role' => $user->role], 'Info', 'Success'
            );

            return;
        }

        // Provisioning gate (LOG2 confirmed): creating a NEW fleet account
        // requires an existing Fleet-origin account request, and initially
        // only the roles in config('fleet.provisioning_roles') are enabled
        // for automatic provisioning. Profile PATCHes of already-linked
        // accounts are unaffected.
        if ($user->fleet_user_id === null) {
            if (! $isFleetOrigin) {
                AuditLogger::log(
                    "Fleet Management provisioning skipped — no Fleet-origin account request ({$user->name})",
                    'Administration', ['user_id' => $user->id, 'event' => $this->event, 'fleet_role' => $fleetRole], 'Info', 'Success'
                );

                return;
            }

            /** @var list<string> $enabledRoles */
            $enabledRoles = config('fleet.provisioning_roles', ['dispatcher', 'maintenance']);
            if (! in_array($fleetRole, $enabledRoles, true)) {
                AuditLogger::log(
                    "Fleet Management provisioning skipped — role {$fleetRole} not yet enabled for automatic provisioning ({$user->name})",
                    'Administration', ['user_id' => $user->id, 'event' => $this->event, 'fleet_role' => $fleetRole], 'Info', 'Success'
                );

                return;
            }
        }

        if (! $api->configured()) {
            AuditLogger::log(
                "Fleet Management sync not configured — skipped {$user->name}",
                'Administration',
                ['user_id' => $user->id, 'event' => $this->event, 'error' => 'FLEET_BASE_URL / FLEET_API_KEY are empty'],
                'Warning', 'Failed'
            );

            return;
        }

        // The Fleet Management (LOG2) contract. `sas_user_id` is our stable,
        // unique id; `employee_id` is optional (LOG2 generates EMP-XXXX when
        // absent); a single `name` field is accepted. No password, no extra
        // keys, and no `status`/`active` — lifecycle operations are deferred
        // (see the gate above), so PATCHes carry identity fields only.
        $sasUserId = (string) config('fleet.sas_id_prefix', 'HIMS-').$user->id;
        $department = $this->clip((string) ($user->department ?? ''), 100);
        if ($department === '') {
            $department = 'Fleet Operations'; // LOG2's standard department
        }

        $payload = [
            'sas_user_id' => $sasUserId,
            'email' => $user->email,
            'name' => $user->name,
            'department' => $department,
            'role' => $fleetRole,
        ];

        if ($user->emp_id !== null && $user->emp_id !== '') {
            $payload['employee_id'] = $this->clip((string) $user->emp_id, 50);
        }

        try {
            if ($user->fleet_user_id !== null) {
                // Controlled profile update for an explicitly linked
                // account — identity fields only, no lifecycle state.
                // Archived accounts are lifecycle territory (deferred):
                // never PATCH them, whatever the triggering event was.
                if ($user->trashed()) {
                    AuditLogger::log(
                        "Fleet Management sync skipped — archived account is off-limits for profile updates ({$user->name})",
                        'Administration', ['user_id' => $user->id, 'event' => $this->event], 'Info', 'Success'
                    );

                    return;
                }

                $api->updateUser((string) $user->fleet_user_id, $payload);
                $action = "Updated {$user->name} ({$user->emp_id}) in Fleet Management (LOG2 role: {$fleetRole})";
            } else {
                $create = $payload + ['send_activation_email' => (bool) config('fleet.send_activation_email', true)];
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
                $user->forceFill(['fleet_user_id' => $storeId])->saveQuietly();
                $action = "Pushed {$user->name} ({$user->emp_id}) to Fleet Management (LOG2 role: {$fleetRole})";
            }
        } catch (FleetApiException $e) {
            if (! $e->terminal) {
                throw $e; // transient — let the queue retry.
            }

            AuditLogger::log(
                "Fleet Management rejected {$user->name} ({$user->emp_id}): ".$e->getMessage(),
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
            ['user_id' => $user->id, 'event' => $this->event, 'fleet_role' => $fleetRole, 'actor_id' => $this->actorId],
            'Info', 'Success'
        );
    }

    /** Terminal failure — attempts exhausted; the human recovery path is audited. */
    public function failed(?Throwable $e): void
    {
        AuditLogger::log(
            "Fleet Management sync FAILED for user #{$this->userId} — re-push with: php artisan fleet:repush {$this->userId}",
            'Administration',
            ['user_id' => $this->userId, 'event' => $this->event, 'error' => $e?->getMessage()],
            'Critical', 'Failed'
        );
    }

    private function clip(string $value, int $max): string
    {
        return Str::limit($value, $max, '');
    }
}
