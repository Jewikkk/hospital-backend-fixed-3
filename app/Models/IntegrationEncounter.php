<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IntegrationEncounter extends Model
{
    protected $fillable = [
        'partner', 'patient_ref', 'encounter_ref', 'encounter_type',
        'started_at', 'ended_at', 'diagnosis_code', 'status', 'patient_id',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function dischargeSummaries(): HasMany
    {
        return $this->hasMany(IntegrationDischargeSummary::class, 'encounter_id');
    }
}
