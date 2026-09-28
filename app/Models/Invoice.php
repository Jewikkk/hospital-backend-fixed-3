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

    public function isOverdue(): bool
    {
        return $this->isPastDue() && (float) $this->paid_amount + 0.01 < (float) $this->total_amount;
    }

    public function isPastDue(): bool
    {
        // No due date means "due upon discharge": it only ages once the
        // patient has actually been discharged, otherwise every open invoice
        // would be overdue the moment it was raised.
        if (! $this->due_date) {
            return false;
        }

        return $this->due_date->startOfDay()->lt(now()->startOfDay());
    }

    /**
     * Move this invoice's status in or out of Overdue.
     *
     * Overdue was a status eleven read sites filtered on — the dashboard
     * tile, the billing KPI, the receivables chart, the "needs action" list —
     * but nothing in the application ever set it. The only Overdue row that
     * existed was one inserted directly by the seeder, so every one of those
     * figures was permanently zero while invoices genuinely sat past their
     * due date. A grace-period setting and a due date were being computed
     * and then ignored.
     *
     * Only the Unpaid/Partially Paid/Overdue trio is touched: Paid and
     * Pending are decided elsewhere and must not be overwritten here.
     *
     * @return bool whether anything changed
     */
    public function refreshOverdueStatus(): bool
    {
        if (! in_array($this->status, ['Unpaid', 'Partially Paid', 'Overdue'], true)) {
            return false;
        }

        $settled = (float) $this->paid_amount + 0.01 >= (float) $this->total_amount;
        $partial = (float) $this->paid_amount > 0;

        $target = match (true) {
            $settled => 'Paid',
            $this->isPastDue() => 'Overdue',
            $partial => 'Partially Paid',
            default => 'Unpaid',
        };

        if ($target === $this->status) {
            return false;
        }

        $this->status = $target;

        return true;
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