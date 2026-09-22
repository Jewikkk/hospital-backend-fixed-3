<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoice extends Model
{
    // Issue #50 Secure Design — voiding soft-deletes instead of destroying
    // financial history. All Invoice:: queries exclude trashed rows, so
    // voided invoices drop out of ledger sums and listings automatically.
    use SoftDeletes;
    protected $fillable = [
        'invoice_no',
        'patient_id',
        'admission_id',
        'department',
        'invoice_date',
        'due_date',
        'total_amount',
        'tax_rate',
        'tax_amount',
        'paid_amount',
        'status',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'total_amount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
    ];

    /**
     * Internal linkage stays out of stray toJson(); API uses InvoiceResource.
     */
    protected $hidden = [
        'patient_id',
        'admission_id',
    ];

    public function getBalanceAttribute(): float
    {
        return round((float) $this->total_amount - (float) $this->paid_amount, 2);
    }

    public function patient(): BelongsTo
    {
        // withTrashed: voided/archived patients must still resolve so
        // historical invoices keep showing who they belong to.
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }
}