<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One billable line in the hospital's price list.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $category
 * @property string $unit
 * @property string $price
 * @property string $department  '' means every department
 * @property bool $active
 * @property int $sort
 */
class ServiceCatalog extends Model
{
    /**
     * Laravel would pluralize this to `service_catalogs`. The table is
     * singular, matching `service_catalog` in the migration.
     */
    protected $table = 'service_catalog';

    public const CATEGORY_ROOM = 'Room & Board';

    public const CATEGORY_PROFESSIONAL = 'Professional Fee';

    public const CATEGORY_LABORATORY = 'Laboratory';

    public const CATEGORY_PHARMACY = 'Pharmacy';

    public const CATEGORY_SUPPLIES = 'Supplies';

    /** Department values that mean "applies to every department". */
    public const GENERIC_DEPARTMENT = '';

    public const UNITS = ['day', 'test', 'item', 'procedure'];

    public const CATEGORIES = [
        self::CATEGORY_ROOM,
        self::CATEGORY_PROFESSIONAL,
        self::CATEGORY_LABORATORY,
        self::CATEGORY_PHARMACY,
        self::CATEGORY_SUPPLIES,
    ];

    protected $fillable = [
        'code',
        'name',
        'category',
        'unit',
        'price',
        'department',
        'active',
        'sort',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'active' => 'boolean',
        'sort' => 'integer',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeCategory(Builder $query, string $category): Builder
    {
        return $query->where('category', $category);
    }

    /** Human label for the department, since '' is not something to print. */
    public function getDepartmentLabelAttribute(): string
    {
        return $this->department === self::GENERIC_DEPARTMENT ? 'All departments' : $this->department;
    }

    /** Line-item description, e.g. "Room & Board — Internal Medicine". */
    public function lineDescription(int $quantity = 1): string
    {
        $per = $this->unit === 'day' && $quantity > 1 ? 'days' : $this->unit;

        return $quantity > 1
            ? sprintf('%s (%d %s)', $this->name, $quantity, $per)
            : $this->name;
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(InvoiceItem::class, 'catalog_item_id');
    }
}