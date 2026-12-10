<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One signed outbound webhook waiting to be delivered to a partner.
 *
 * Statuses:
 *   PENDING - queued, eligible for DeliverIntegrationWebhook
 *   SENT    - partner acknowledged with a 2xx; terminal
 *   FAILED  - retry scheduled (next_attempt_at)
 *   DEAD    - retries exhausted or terminal 4xx; needs a human decision
 *
 * The `payload` is the exact raw body that is signed; only the per-attempt
 * timestamp/signature change between retries. Dedupe is (partner, event_id).
 */
class IntegrationWebhookOutbox extends Model
{
    protected $table = 'integration_webhook_outbox';

    public const STATUS_PENDING = 'PENDING';

    public const STATUS_SENT = 'SENT';

    public const STATUS_FAILED = 'FAILED';

    public const STATUS_DEAD = 'DEAD';

    protected $fillable = [
        'partner', 'event_id', 'endpoint', 'payload', 'status',
        'attempts', 'next_attempt_at', 'last_error', 'response_status', 'response_body',
    ];

    protected $casts = [
        'response_body' => 'array',
        'next_attempt_at' => 'datetime',
        'attempts' => 'integer',
        'response_status' => 'integer',
    ];

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeFailed($query)
    {
        return $query->where('status', self::STATUS_FAILED);
    }

    public function scopeDue($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now());
        });
    }

    public function markSent(?int $responseStatus, ?array $responseBody): void
    {
        $this->forceFill([
            'status' => self::STATUS_SENT,
            'response_status' => $responseStatus,
            'response_body' => $responseBody,
            'last_error' => null,
            'next_attempt_at' => null,
        ])->save();
    }

    public function markAttempted(string $error, ?int $retryAfterSeconds, bool $dead): void
    {
        $this->forceFill([
            'status' => $dead ? self::STATUS_DEAD : self::STATUS_FAILED,
            'attempts' => (int) $this->attempts + 1,
            'last_error' => $error,
            'next_attempt_at' => $dead ? null : now()->addSeconds($retryAfterSeconds ?? 30),
        ])->save();
    }

    /** Re-queue a FAILED/DEAD row, reusing the original payload + event id. */
    public function queueForRetry(): void
    {
        $this->forceFill([
            'status' => self::STATUS_PENDING,
            'attempts' => 0,
            'last_error' => null,
            'next_attempt_at' => null,
            'response_status' => null,
            'response_body' => null,
        ])->save();
    }
}
