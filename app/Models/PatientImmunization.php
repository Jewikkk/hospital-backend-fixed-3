<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientImmunization extends Model
{
    protected $table = 'patients_immunizations';

    protected $fillable = [
        'patient_id',
        'vaccine',
        'date_administered',
        'next_due',
        'status',
    ];

    protected $casts = [
        'date_administered' => 'date',
        'next_due' => 'date',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }
}
