<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DischargeChecklistItem extends Model
{
    public const TYPES = ['Billing', 'Insurance', 'Pharmacy', 'Lab'];

    public const STATUS_PENDING = 'Pending';

    public const STATUS_CLEARED = 'Cleared';

    protected $fillable = [
        'clearance_id',
        'type',
        'status',
        'cleared_by',
        'cleared_at',
    ];

    protected $casts = [
        'cleared_at' => 'datetime',
    ];

    public function clearance(): BelongsTo
    {
        return $this->belongsTo(DischargeClearance::class, 'clearance_id');
    }

    public function isCleared(): bool
    {
        return $this->status === self::STATUS_CLEARED;
    }
}
