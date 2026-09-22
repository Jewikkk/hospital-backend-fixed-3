<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    public const STATUS_COMPLETED = 'Completed';
    public const STATUS_PENDING = 'Pending';
    public const STATUS_REFUNDED = 'Refunded';

    /**
     * Money lens: only Completed payments count as collected revenue.
     * Pending rows are listed but excluded from money sums; Refunded
     * rows are labeled reversals (listed, excluded from money sums).
     */
    public function scopeCollected($query)
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }

    public function scopeReversals($query)
    {
        return $query->where('status', self::STATUS_REFUNDED);
    }

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    protected $fillable = [
        'receipt_no',
        'invoice_id',
        'patient_id',
        'payment_date',
        'payment_method',
        'payer',
        'amount_paid',
        'status',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'amount_paid' => 'decimal:2',
    ];

    protected $hidden = [
        'patient_id',
        'invoice_id',
        'payer',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}