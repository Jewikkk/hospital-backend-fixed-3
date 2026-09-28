<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An amount an insurer has agreed to cover, raised when a claim is approved.
 *
 * Pending  - approved but the insurer has not paid yet. Reduces what the
 *            patient owes so discharge is not blocked on money they will
 *            never hand over, while the receivable stays visible.
 * Settled  - the insurer's remittance was received and a Payment exists.
 * Void     - the approval was withdrawn or the claim rejected.
 *
 * Only Pending and Settled reduce a balance; Void does not.
 */
class InsuranceCredit extends Model
{
    public const STATUS_PENDING = 'Pending';

    public const STATUS_SETTLED = 'Settled';

    public const STATUS_VOID = 'Void';

    protected $fillable = [
        'claim_id',
        'patient_id',
        'admission_id',
        'amount',
        'status',
        'payment_id',
        'settled_on',
        'created_by',
        'note',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'settled_on' => 'date',
    ];

    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** Credits that currently reduce a patient balance. */
    public function scopeCounting(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_SETTLED]);
    }

    public function isCounting(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_SETTLED], true);
    }
}
