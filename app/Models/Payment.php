<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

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

    /**
     * Display class + icon for a payment method chip.
     *
     * This lived as a closure copied into four blades, and the copies had
     * already drifted: only two of them handled a voided method. Kept here so
     * the ledger, the payments list, the receipt list and the receipts list
     * cannot disagree again.
     *
     * The legacy names (GCash, Maya, BDO Bank) still resolve, because rows
     * written before the method list was narrowed are still in the table.
     */
    public static function methodChip(?string $method): array
    {
        $m = Str::lower((string) $method);

        if (Str::contains($m, 'void')) {
            return ['void', 'fa-ban'];
        }
        if (Str::contains($m, 'insurance') || Str::contains($m, 'philhealth') || Str::contains($m, 'hmo')) {
            return ['insurance', 'fa-hand-holding-medical'];
        }
        if (Str::contains($m, 'e-wallet') || Str::contains($m, 'wallet') || Str::contains($m, 'gcash') || Str::contains($m, 'maya')) {
            return ['wallet', 'fa-wallet'];
        }
        if (Str::contains($m, 'card')) {
            return ['card', 'fa-credit-card'];
        }
        if (Str::contains($m, 'bank') || Str::contains($m, 'bdo')) {
            return ['bank', 'fa-building-columns'];
        }

        return ['cash', 'fa-money-bill'];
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
