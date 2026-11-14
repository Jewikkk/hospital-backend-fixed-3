<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientSurgery extends Model
{
    protected $table = 'patients_surgeries';

    protected $fillable = [
        'patient_id',
        'procedure',
        'surgery_date',
        'surgeon',
        'facility',
        'notes',
    ];

    protected $casts = [
        'surgery_date' => 'date',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }
}
