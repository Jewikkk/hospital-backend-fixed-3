<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One committed GL posting waiting to be delivered to FIN-CORE.
 *
 * Statuses mirror the delivery lifecycle:
 *   PENDING  - queued, eligible for PostGlEntryJob
 *   POSTED   - FIN-CORE acknowledged; terminal
 *   REJECTED - terminal 4xx, or an invalid/unbalanced entry refused by the
 *              balance guard before dispatch; data/mapping must be corrected
 *   FAILED   - retries exhausted; needs a human decision (finance:repush)
 */
class GlJournalOutbox extends Model
{
    // The table is intentionally singular; Eloquent's default plural would
    // look for gl_journal_outboxes.
    protected $table = 'gl_journal_outbox';

    public const STATUS_PENDING = 'PENDING';

    public const STATUS_POSTED = 'POSTED';

    public const STATUS_REJECTED = 'REJECTED';

    public const STATUS_FAILED = 'FAILED';

    protected $fillable = [
        'partner',
        'event_key',
        'event_type',
        'document_type',
        'document_no',
        'patient_ref',
        'admission_ref',
        'receipt_no',
        'claim_no',
        'amount',
        'payload',
        'status',
        'attempts',
        'next_attempt_at',
        'last_error',
        'response_body',
        'gl_entry_id',
        'posted_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payload' => 'array',
        'response_body' => 'array',
        'next_attempt_at' => 'datetime',
        'posted_at' => 'datetime',
        'attempts' => 'integer',
    ];

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeDue($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now());
        });
    }

    /** Called on every delivery attempt (including the last one). */
    public function markAttempted(string $error, ?int $retryAfterSeconds = null): void
    {
        $this->attempts = (int) $this->attempts + 1;
        $this->last_error = $error;
        $this->next_attempt_at = $retryAfterSeconds !== null
            ? now()->addSeconds($retryAfterSeconds)
            : null;
        $this->save();
    }

    public function markPosted(array $response, ?string $glEntryId): void
    {
        $this->forceFill([
            'status' => self::STATUS_POSTED,
            'response_body' => $response,
            'gl_entry_id' => $glEntryId,
            'posted_at' => now(),
            'last_error' => null,
            'next_attempt_at' => null,
        ])->save();
    }

    public function markRejected(string $error, array $response): void
    {
        $this->forceFill([
            'status' => self::STATUS_REJECTED,
            'response_body' => $response,
            'last_error' => $error,
            'next_attempt_at' => null,
        ])->save();
    }

    public function markFailed(string $error): void
    {
        $this->forceFill([
            'status' => self::STATUS_FAILED,
            'last_error' => $error,
            'next_attempt_at' => null,
        ])->save();
    }

    public function queueForRetry(): void
    {
        $this->forceFill([
            'status' => self::STATUS_PENDING,
            'attempts' => 0,
            'last_error' => null,
            'next_attempt_at' => null,
            'response_body' => null,
            'gl_entry_id' => null,
            'posted_at' => null,
        ])->save();
    }
}
