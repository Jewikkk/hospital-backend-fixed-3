<?php

namespace App\Console\Commands;

use App\Models\UserAccountRequest;
use App\Services\AuditLogger;
use App\Services\FleetApiException;
use App\Services\FleetApiService;
use Illuminate\Console\Command;

/**
 * Recovery for fleet rejections whose callback failed at dismiss time.
 *
 * The HIMS decision (Dismissed + reason + reviewer) is already recorded
 * locally; this command replays only the missing LOG2 reject callback for
 * rows flagged `fleet_reject_pending` in their payload, clearing the flag
 * on success. Safe to re-run: recovered rows are skipped, and a reject
 * LOG2 already recorded is harmless to replay.
 */
class RetryFleetRejectsCommand extends Command
{
    protected $signature = 'fleet:retry-rejects';

    protected $description = 'Replay failed Fleet (LOG2) rejection callbacks for locally dismissed requests';

    public function handle(FleetApiService $api): int
    {
        if (! $api->enabled()) {
            $this->warn('Fleet Management sync is disabled (FLEET_SYNC_ENABLED=false). Nothing was retried.');

            return self::FAILURE;
        }

        if (! $api->configured()) {
            $this->error('Fleet Management sync is not configured (FLEET_BASE_URL / FLEET_API_KEY are empty).');

            return self::FAILURE;
        }

        $pending = UserAccountRequest::where('source', 'fleet')
            ->where('status', UserAccountRequest::STATUS_DISMISSED)
            ->get()
            ->filter(fn (UserAccountRequest $request) => is_array($request->payload)
                && ($request->payload['fleet_reject_pending'] ?? false) === true);

        if ($pending->isEmpty()) {
            $this->info('No fleet rejections are awaiting recovery.');

            return self::SUCCESS;
        }

        $recovered = 0;
        $failed = 0;

        foreach ($pending as $request) {
            $number = $this->requestNumber($request);
            if ($number === null) {
                $failed++;
                $this->error("Request #{$request->id} has no request number — flag left in place for manual fixing.");

                continue;
            }

            try {
                $api->rejectAccountRequest(
                    $number,
                    (string) ($request->dismiss_reason ?? 'Rejected in HIMS'),
                    (string) ($request->reviewer?->name ?? 'HIMS Administrator'),
                );
            } catch (FleetApiException $e) {
                $failed++;
                $this->error("Reject replay failed for {$request->name}: ".$e->getMessage());
                AuditLogger::log(
                    "Fleet Management reject recovery failed for {$request->name}: ".$e->getMessage(),
                    'Administration',
                    ['source' => 'fleet', 'external_ref' => $request->external_ref, 'error' => $e->getMessage()],
                    'Warning', 'Failed'
                );

                continue;
            }

            $payload = $request->payload;
            unset($payload['fleet_reject_pending']);
            $request->forceFill(['payload' => $payload])->saveQuietly();

            $recovered++;
            $this->info("Recovered rejection for {$request->name} ({$number}).");
            AuditLogger::log(
                "Fleet Management rejection recovered for {$request->name}",
                'Administration',
                ['source' => 'fleet', 'external_ref' => $request->external_ref, 'request_number' => $number],
                'Info', 'Success'
            );
        }

        $this->info("Fleet reject recovery complete — recovered {$recovered}; still failing {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function requestNumber(UserAccountRequest $request): ?string
    {
        $payload = $request->payload;
        if (is_array($payload)) {
            $n = $payload['request_number'] ?? $payload['requestNumber'] ?? $payload['request_id'] ?? null;
            if (is_string($n) && $n !== '') {
                return $n;
            }
        }

        return $request->external_ref ?: null;
    }
}
