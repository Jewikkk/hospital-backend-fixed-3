<?php

namespace App\Services;

use App\Jobs\DeliverIntegrationWebhook;
use App\Models\IntegrationClinicalDocument;
use App\Models\IntegrationWebhookOutbox;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Outbound (HIMS -> PatientCare) signed-webhook delivery.
 *
 * Contract (PatientCare, EMRS leg):
 *   POST {webhook_url}                       (PatientCare API v1)
 *   X-Partner-Code      <our partner code>   e.g. emrs
 *   X-Integration-Key   <their issued key>
 *   X-Webhook-Timestamp <decimal unix ts>
 *   X-Webhook-Signature lowercase_hex(HMAC-SHA256(secret, ts + "." + raw_body))
 *   X-Event-Id          stable dedupe id     ((partner, event_id))
 *   Content-Type: application/json
 *
 * NO Authorization header is sent (the receiver rejects it). Only opaque
 * references + status are sent; no PHI, names, or clinical narrative.
 */
class IntegrationWebhookService
{
    public function __construct(private readonly WebhookSigner $signer) {}

    /**
     * Queue a signed clinical-document webhook for a partner. No-op (returns
     * null) when the outbound webhook leg is disabled or not fully configured.
     */
    public function queueClinicalDocument(IntegrationClinicalDocument $document): ?IntegrationWebhookOutbox
    {
        $partner = $document->partner ?: IntegrationClinicalDocument::PARTNER;

        if (! $this->isConfigured($partner)) {
            return null;
        }

        $endpoint = (string) config("integrations.partners.{$partner}.webhook_url");
        $payload = [
            'event_id' => $this->eventIdFor($document),
            'encounter_ref' => $document->encounter_ref,
            'document_ref' => $document->document_ref,
            'status' => $document->status,
        ];

        // json_encode ONCE; sign and send these exact bytes.
        $raw = (string) json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $outbox = IntegrationWebhookOutbox::firstOrCreate(
            ['partner' => $partner, 'event_id' => $payload['event_id']],
            ['endpoint' => $endpoint, 'payload' => $raw, 'status' => IntegrationWebhookOutbox::STATUS_PENDING],
        );

        // A terminal replay of an already-sent event must not be re-dispatched.
        if ($outbox->wasRecentlyCreated || $outbox->status !== IntegrationWebhookOutbox::STATUS_SENT) {
            DeliverIntegrationWebhook::dispatch($outbox->id);
        }

        return $outbox;
    }

    /** Perform one delivery attempt and update the outbox row. */
    public function send(IntegrationWebhookOutbox $outbox): void
    {
        if ($outbox->status === IntegrationWebhookOutbox::STATUS_SENT
            || $outbox->status === IntegrationWebhookOutbox::STATUS_DEAD) {
            return;
        }

        $partner = $outbox->partner;
        $endpoint = (string) ($outbox->endpoint ?: config("integrations.partners.{$partner}.webhook_url"));

        if ($endpoint === '' || ! $this->isConfigured($partner)) {
            // Disabled or incomplete configuration: leave the row untouched
            // (not retry-poisoned); it can go out once configured.
            return;
        }

        $raw = (string) $outbox->payload;
        $secret = (string) config("integrations.partners.{$partner}.webhook_secret");
        $timestamp = now()->timestamp;
        $signature = $this->signer->sign($raw, $secret, $timestamp);

        $headers = [
            'X-Partner-Code' => (string) config("integrations.partners.{$partner}.code", $partner),
            'X-Integration-Key' => (string) config("integrations.partners.{$partner}.integration_key"),
            'X-Webhook-Timestamp' => (string) $timestamp,
            'X-Webhook-Signature' => $signature,
            'X-Event-Id' => (string) $outbox->event_id,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            // Deliberately NO Authorization header (receiver rejects it).
        ];

        try {
            $response = Http::withHeaders($headers)
                ->withBody($raw, 'application/json')
                ->connectTimeout(5)
                ->timeout(15)
                ->post($endpoint);
        } catch (\Throwable $e) {
            // Transport error: retryable.
            $this->fail($outbox, 'Transport error: '.$e->getMessage(), null, null, retryable: true);

            return;
        }

        $status = $response->status();
        $body = $response->json();

        if ($response->successful()) { // any 2xx
            $outbox->markSent($status, is_array($body) ? $body : null);
            $this->audit($outbox, 'WEBHOOK_SENT', 'SUCCESS', $status);

            return;
        }

        // 4xx (other than 429) is terminal; 429 + 5xx are retryable.
        $retryable = $status === 429 || $status >= 500;
        $excerpt = trim(substr((string) $response->body(), 0, 500));
        $this->fail($outbox, "HTTP {$status}: {$excerpt}", $status, is_array($body) ? $body : null, retryable: $retryable);
    }

    /** Outbound webhook leg is on AND fully configured. */
    public function isConfigured(string $partner): bool
    {
        if (! (bool) config("integrations.partners.{$partner}.webhook_enabled", false)) {
            return false;
        }

        return config("integrations.partners.{$partner}.webhook_url") !== null
            && (string) config("integrations.partners.{$partner}.webhook_url") !== ''
            && (string) config("integrations.partners.{$partner}.webhook_secret") !== ''
            && (string) config("integrations.partners.{$partner}.integration_key") !== '';
    }

    /** Stable per-event id <=191 chars; repeated event re-delivers safely. */
    private function eventIdFor(IntegrationClinicalDocument $document): string
    {
        return 'emrs-doc-'.hash('sha256', $document->document_ref.':'.$document->status);
    }

    /** @param  array<string,mixed>|null  $responseBody */
    private function fail(IntegrationWebhookOutbox $outbox, string $error, ?int $status, ?array $responseBody, bool $retryable): void
    {
        $maxAttempts = max(1, (int) config('integrations.webhook_max_attempts', 8));
        $attempts = (int) $outbox->attempts + 1;
        $dead = ! $retryable || $attempts >= $maxAttempts;
        $delay = min(3600, 30 * (2 ** min($attempts - 1, 7)));

        $outbox->markAttempted($error, $delay, $dead);
        if ($status !== null) {
            $outbox->forceFill(['response_status' => $status, 'response_body' => $responseBody])->save();
        }

        $this->audit($outbox, $dead ? 'WEBHOOK_DEAD' : 'WEBHOOK_FAILED', 'FAILURE', $status, ['error' => substr($error, 0, 200)]);
        Log::warning('Integration webhook delivery failed; retry handling continues.', [
            'partner' => $outbox->partner, 'outbox_id' => $outbox->id, 'attempt' => $attempts, 'dead' => $dead,
        ]);
    }

    /** @param  array<string,mixed>  $extra */
    private function audit(IntegrationWebhookOutbox $outbox, string $action, string $result, ?int $status = null, array $extra = []): void
    {
        try {
            AuditLogger::log(
                'Integration webhook '.$action,
                'Integrations',
                array_merge([
                    'partner' => $outbox->partner,
                    'event_id' => $outbox->event_id,
                    'outbox_id' => $outbox->id,
                    'response_status' => $status,
                ], $extra),
                'Info',
                $result,
            );
        } catch (\Throwable $e) {
            // Auditing must never break delivery.
            Log::warning('Could not write integration webhook audit.', ['error' => $e->getMessage()]);
        }
    }
}
