<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationDischargeSummary extends Model
{
    protected $fillable = [
        'partner', 'encounter_id', 'discharge_ref', 'discharged_at',
    ];

    protected $casts = [
        'discharged_at' => 'datetime',
    ];

    public function encounter(): BelongsTo
    {
        return $this->belongsTo(IntegrationEncounter::class, 'encounter_id');
    }
}
