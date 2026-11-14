<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientCondition extends Model
{
    protected $table = 'patients_conditions';

    protected $fillable = [
        'patient_id',
        'condition',
        'diagnosis_date',
        'status',
        'severity',
        'notes',
    ];

    protected $casts = [
        'diagnosis_date' => 'date',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }
}
