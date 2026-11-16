<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CoreHrAccountPushService;
use App\Services\CoreHrPushException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Push the "account created in HIMS" payload to Core HR.
 *
 * Dispatched AFTER the account transaction commits (the account exists
 * even if Core HR is down — it never waits for, nor is rolled back over,
 * the integration). Retries 5xx/transport failures with backoff; 4xx
 * answers are terminal (no retry) — the caller asked us to stop.
 *
 * When the deployment has no queue worker (HostForge without cron +
 * queue:work), the call site swallows any exception this job throws so
 * account creation can never 500 because Core HR is unreachable; the
 * audit trail still records the outcome either way.
 */
class PushAccountToCoreHr implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60, 300];

    public int $timeout = 20;

    /**
     * @param  string  $source  'sprs'|'ibms'|'corehr'|'manual' — origin of the data
     * @param  string|null  $externalRef  the partner's reference (null for manual accounts)
     * @param  string|null  $requestedAt  ISO8601, when the partner pushed the request (null for manual)
     * @param  string  $approvedAt  ISO8601, when the admin created the account
     * @param  int|null  $reviewedByUserId  the admin who approved (null when re-pushed manually from CLI)
     */
    public function __construct(
        public int $userId,
        public ?int $requestId,
        public ?int $reviewedByUserId,
        public string $source,
        public ?string $externalRef,
        public ?string $requestedAt,
        public string $approvedAt,
    ) {}

    public function handle(CoreHrAccountPushService $service): void
    {
        if (! $service->enabled()) {
            AuditLogger::log(
                "Core HR push disabled (COREHR_PUSH_ENABLED=false) — skipped for user #{$this->userId}",
                'Administration',
                ['user_id' => $this->userId, 'source' => $this->source, 'external_ref' => $this->externalRef],
                'Info', 'Success'
            );

            return;
        }

        $user = User::find($this->userId);
        if (! $user) {
            // Account was deleted between creation and (queued) dispatch —
            // nothing to sync; treat as terminal without failing the job.
            AuditLogger::log(
                "Core HR push skipped — user #{$this->userId} no longer exists",
                'Administration',
                ['source' => $this->source, 'external_ref' => $this->externalRef],
                'Info', 'Failed'
            );

            return;
        }

        try {
            $result = $service->push($this->buildPayload($user));
        } catch (CoreHrPushException $e) {
            // Transient — let the queue retry. failed() writes the audit
            // line when attempts are exhausted (or $this->attempts()==1
            // for sync queues, where the caller also swallows it).
            throw $e;
        }

        if ($result['ok']) {
            AuditLogger::log(
                "Pushed account {$user->name} ({$user->emp_id}) to Core HR",
                'Administration',
                ['user_id' => $user->id, 'emp_id' => $user->emp_id, 'source' => $this->source, 'external_ref' => $this->externalRef, 'http_status' => $result['status']],
                'Info', 'Success'
            );
        } else {
            // 4xx or disabled — terminal, do NOT retry (it is the same payload).
            AuditLogger::log(
                "Core HR rejected account {$user->name} ({$user->emp_id})".($result['status'] ? " — HTTP {$result['status']}" : ''),
                'Administration',
                ['user_id' => $user->id, 'emp_id' => $user->emp_id, 'source' => $this->source, 'external_ref' => $this->externalRef, 'http_status' => $result['status'], 'response' => $result['body']],
                'Warning', 'Failed'
            );
        }
    }

    /**
     * Terminal failure — attempts exhausted (queue driver) or thrown under
     * a finally-less worker. Explicit, attributable, with the recovery path.
     */
    public function failed(?Throwable $e): void
    {
        $details = [
            'user_id' => $this->userId,
            'source' => $this->source,
            'external_ref' => $this->externalRef,
            'error' => $e?->getMessage(),
        ];

        try {
            $empId = User::whereKey($this->userId)->value('emp_id');
            $action = "Core HR push FAILED for user #{$this->userId}".($empId ? " ({$empId})" : '').
                " — re-push with: php artisan corehr:repush {$this->userId}";
        } catch (Throwable) {
            $action = "Core HR push FAILED for user #{$this->userId} — re-push with: php artisan corehr:repush {$this->userId}";
        }

        AuditLogger::log($action, 'Administration', $details, 'Critical', 'Failed');
    }

    /**
     * The exact wire payload. Public and side-effect free so tests and
     * corehr:repush can inspect it without HTTP.
     *
     * @return array<string, mixed>
     */
    public function buildPayload(User $user): array
    {
        $reviewer = User::find($this->reviewedByUserId);

        return [
            'hims_user_id' => $user->id,
            'emp_id' => $user->emp_id,
            'name' => $user->name,
            'email' => $user->email,
            'department' => $user->department,
            'role' => $user->role,
            'user_type' => $user->user_type ?: User::userTypeForRole($user->role),
            'source' => $this->source,
            'external_ref' => $this->externalRef,
            'requested_at' => $this->requestedAt,
            'reviewed_by' => $reviewer
                ? ['user_id' => $reviewer->id, 'name' => $reviewer->name]
                : ['user_id' => $this->reviewedByUserId, 'name' => null],
            'approved_at' => $this->approvedAt,
        ];
    }
}
