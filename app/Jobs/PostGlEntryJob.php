<?php

namespace App\Jobs;

use App\Models\GlJournalOutbox;
use App\Services\AuditLogger;
use App\Services\FinanceGlPayloadBuilder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Deliver one committed GL journal entry to FIN-CORE.
 *
 * Mirrors PushUserToSupplyChain: 3 tries with 10/60/300s backoff, 4xx is
 * terminal (they rejected the payload; resending is pointless), 5xx and
 * transport errors are retryable. The outbox row is the source of truth for
 * what was sent — the payload is the exact JSON that went on the wire.
 */
class PostGlEntryJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int,int> */
    public array $backoff = [10, 60, 300];

    public int $timeout = 20;

    public function __construct(public int $outboxId) {}

    public function handle(): void
    {
        if (! config('finance.enabled')) {
            return;
        }

        $row = GlJournalOutbox::find($this->outboxId);
        if (! $row || $row->status === GlJournalOutbox::STATUS_POSTED) {
            return;
        }

        // Defense in depth: re-validate at delivery time. A row queued before
        // the guard existed, or manually re-queued after fixing a mapping,
        // still cannot put an unbalanced entry on the wire.
        if (($error = FinanceGlPayloadBuilder::validationError((array) $row->payload)) !== null) {
            $row->markRejected($error, []);
            $this->audit($row, "FIN-CORE journal entry refused at delivery — {$row->event_key}: {$error}", 'Critical', 'Failed');

            return;
        }

        $baseUrl = (string) config('finance.base_url', '');
        $apiKey = (string) config('finance.api_key', '');
        if ($baseUrl === '' || $apiKey === '') {
            $row->markFailed('FINANCE_CORE_BASE_URL / FINANCE_CORE_API_KEY are empty.');
            $this->audit($row, 'FIN-CORE posting skipped — not configured', 'Warning', 'Failed');

            return;
        }

        $payload = (array) $row->payload;
        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Idempotency-Key' => (string) ($payload['idempotency_key'] ?? $row->event_key),
            'X-Request-ID' => (string) ($payload['request_id'] ?? ''),
        ];
        if (strtolower((string) config('finance.auth_header', 'bearer')) === 'x-api-key') {
            $headers['X-API-Key'] = $apiKey;
        } else {
            $headers['Authorization'] = 'Bearer '.$apiKey;
        }

        $attempt = (int) $row->attempts + 1;
        $row->markAttempted('Attempt '.$attempt.' in flight', $this->retryAfter($attempt));

        $url = $baseUrl.'/'.ltrim((string) config('finance.gl_path', '/api/gl/journal-entries'), '/');
        $pending = Http::withHeaders($headers)->timeout((int) config('finance.timeout', 20));
        if (! config('finance.verify_ssl', true)) {
            $pending->withoutVerifying();
        }

        try {
            $response = $pending->post($url, $payload);
        } catch (Throwable $e) {
            // Transport failure: leave the row PENDING with a fresh backoff and
            // let the queue retry. failed() closes it after the last attempt.
            throw $e;
        }

        $json = $response->json();
        $json = is_array($json) ? $json : [];
        $explicit = strtoupper((string) (data_get($json, 'status') ?? data_get($json, 'data.status') ?? ''));

        if ($response->successful()) {
            if (in_array($explicit, ['REJECTED', 'FAILED', 'ERROR'], true)) {
                $row->markRejected($explicit, $json);
                $this->audit($row, "FIN-CORE rejected {$row->event_key}: {$explicit}", 'Warning', 'Failed');

                return;
            }

            $glId = data_get($json, 'gl_entry_id') ?? data_get($json, 'data.gl_entry_id');
            $row->markPosted($json, $glId !== null ? (string) $glId : null);
            $this->audit($row, "Posted {$row->event_key} to FIN-CORE", 'Info', 'Success');

            return;
        }

        if ($response->clientError()) {
            // 4xx: do not retry the same bytes.
            $message = $response->json('message') ?? $response->body();
            $row->markRejected('HTTP '.$response->status().': '.$message, $json);
            $this->audit($row, "FIN-CORE returned HTTP {$response->status()} for {$row->event_key}", 'Warning', 'Failed');

            return;
        }

        // 5xx: retry. Rethrowing is what makes the queue observe the failure.
        throw new RequestException($response);
    }

    /** Terminal failure — attempts exhausted; recovery is a human command. */
    public function failed(?Throwable $e = null): void
    {
        $row = GlJournalOutbox::find($this->outboxId);
        if (! $row || $row->status === GlJournalOutbox::STATUS_POSTED) {
            return;
        }

        $row->markFailed($e?->getMessage() ?? 'Unknown delivery failure');
        $this->audit(
            $row,
            "FIN-CORE posting FAILED for {$row->event_key} — re-push with: php artisan finance:repush {$row->event_key}",
            'Critical',
            'Failed'
        );
    }

    private function retryAfter(int $attempt): int
    {
        return $this->backoff[min(max($attempt - 1, 0), count($this->backoff) - 1)];
    }

    private function audit(GlJournalOutbox $row, string $action, string $severity, string $status): void
    {
        AuditLogger::log(
            $action,
            'Integrations',
            [
                'outbox_id' => $row->id,
                'event_key' => $row->event_key,
                'event_type' => $row->event_type,
                'document_no' => $row->document_no,
                'attempts' => $row->attempts,
            ],
            $severity,
            $status
        );
    }
}
