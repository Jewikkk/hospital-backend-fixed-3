<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Not yet a receivable. Exists to be reviewed and adjusted by someone with
     * billing authority before it counts for anything.
     *
     * A draft is excluded from every money path by the global scope below, so
     * it cannot inflate receivables, distort a KPI, or block a discharge.
     */
    public const STATUS_DRAFT = 'Draft';

    public const STATUS_UNPAID = 'Unpaid';

    public const STATUS_PARTIAL = 'Partially Paid';

    public const STATUS_PAID = 'Paid';

    public const STATUS_OVERDUE = 'Overdue';

    /**
     * Statuses that represent a real receivable. The default global scope is
     * "not a draft", so this list exists for the places that must be explicit
     * about it rather than for every query.
     */
    public const RECEIVABLE_STATUSES = [
        self::STATUS_UNPAID,
        self::STATUS_PARTIAL,
        self::STATUS_PAID,
        self::STATUS_OVERDUE,
    ];

    public const ALL_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_UNPAID,
        self::STATUS_PARTIAL,
        self::STATUS_PAID,
        self::STATUS_OVERDUE,
    ];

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
        'finalized_at',
        'finalized_by',
        // Set by the application only. Hidden from serialization below, so it
        // never reaches an API resource or a stray toJson().
        'open_draft_key',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'total_amount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'finalized_at' => 'datetime',
    ];

    /**
     * A draft is not money.
     *
     * Applied as a global scope rather than a status filter at each call site
     * because `Invoice::sum('total_amount')` appears at fifteen places -
     * PatientBalance, the billing KPIs, the receivables chart, the dashboard,
     * the outstanding-invoice notification count. Filtering per call site would
     * have meant trusting fifteen separate edits to stay in step; a draft would
     * have leaked into a receivable the first time one was missed. Here the
     * only way to see a draft is to ask for it.
     *
     * Use withDrafts() on the billing list, the invoice detail page and the
     * draft filter.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('excludeDrafts', function (Builder $query) {
            $query->where($query->qualifyColumn('status'), '!=', self::STATUS_DRAFT);
        });
    }

    public function scopeWithDrafts(Builder $query): Builder
    {
        return $query->withoutGlobalScope('excludeDrafts');
    }

    public function scopeDrafts(Builder $query): Builder
    {
        return $query->withoutGlobalScope('excludeDrafts')
            ->where('status', self::STATUS_DRAFT);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    /**
     * The database-level guarantee that a patient cannot have two open drafts
     * for the same stay. See migration 2026_10_02_000002.
     */
    public static function draftKey(int $patientId, ?int $admissionId, ?string $invoiceDate = null): string
    {
        if ($admissionId) {
            return "p:{$patientId}|a:{$admissionId}";
        }

        // Outpatient: one draft per patient per day, so a second click on the
        // same day lands on the same document instead of a second invoice.
        return "p:{$patientId}|d:".($invoiceDate ?? now()->toDateString());
    }

    public function finalizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    /**
     * Internal linkage stays out of stray toJson(); API uses InvoiceResource.
     */
    protected $hidden = [
        'patient_id',
        'admission_id',
        'open_draft_key',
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
     * Only the Unpaid/Partially Paid/Overdue trio is touched. Paid is decided
     * by payments and Draft by finalization, so neither may be overwritten
     * here - a draft must not quietly age itself into Overdue.
     *
     * @return bool whether anything changed
     */
    public function refreshOverdueStatus(): bool
    {
        if (! in_array($this->status, [self::STATUS_UNPAID, self::STATUS_PARTIAL, self::STATUS_OVERDUE], true)) {
            return false;
        }

        $settled = (float) $this->paid_amount + 0.01 >= (float) $this->total_amount;
        $partial = (float) $this->paid_amount > 0;

        $target = match (true) {
            $settled => self::STATUS_PAID,
            $this->isPastDue() => self::STATUS_OVERDUE,
            $partial => self::STATUS_PARTIAL,
            default => self::STATUS_UNPAID,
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
