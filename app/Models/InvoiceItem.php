<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line on a bill.
 *
 * @property int $id
 * @property int $invoice_id
 * @property string $description
 * @property string $amount
 * @property string|null $quantity
 * @property string|null $unit_price
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int|null $catalog_item_id
 */
class InvoiceItem extends Model
{
    /** Line generated from a Released lab request. */
    public const SOURCE_LAB = 'lab_request';

    /** Line generated from a Dispensed prescription item. */
    public const SOURCE_PHARMACY = 'prescription';

    /** Room & Board / professional fee, derived from the admission itself. */
    public const SOURCE_ADMISSION = 'admission';

    /** Typed by a human in the create-invoice form. */
    public const SOURCE_MANUAL = 'manual';

    protected $fillable = [
        'invoice_id',
        'description',
        'amount',
        'quantity',
        'unit_price',
        'source_type',
        'source_id',
        'catalog_item_id',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'quantity' => 'decimal:2',
        'unit_price' => 'decimal:2',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * The price-list row that produced this line.
     *
     * nullOnDelete rather than cascade: the item's own amount and description
     * stay, so the bill still says what was charged even if the catalog row is
     * ever removed.
     */
    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(ServiceCatalog::class, 'catalog_item_id');
    }

    /** True when the EMR record behind this line has gone away. */
    public function isOrphaned(): bool
    {
        return $this->source_type !== null && $this->source_id !== null && $this->source_type !== self::SOURCE_MANUAL;
    }
}
