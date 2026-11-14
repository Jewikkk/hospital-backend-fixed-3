<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DischargeClearance extends Model
{
    protected $fillable = [
        'patient_id',
        'admission_id',
        'room',
        'bed',
        'attending_physician',
        'discharge_date',
    ];

    // SECURITY: status/progress/last_updated are NOT fillable — they control discharge workflow
    // and must only be set via trusted controller logic (forceFill/update inside transaction),
    // preventing privilege escalation via mass assignment.
    protected $guarded = ['id', 'status', 'progress', 'last_updated'];

    protected $casts = [
        'discharge_date' => 'date',
        'last_updated' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(DischargeChecklistItem::class, 'clearance_id');
    }

    /**
     * Issue #50 Secure Design — every clearance carries one checklist row
     * per tracked type. Historical rows are backfilled by migration
     * 2026_09_05_000003; this hook covers clearances created afterwards.
     */
    protected static function booted(): void
    {
        static::created(function (DischargeClearance $clearance) {
            foreach (DischargeChecklistItem::TYPES as $type) {
                DischargeChecklistItem::firstOrCreate(
                    ['clearance_id' => $clearance->id, 'type' => $type],
                    ['status' => DischargeChecklistItem::STATUS_PENDING]
                );
            }
        });
    }
}
