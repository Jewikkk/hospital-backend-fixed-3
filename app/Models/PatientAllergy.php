<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientAllergy extends Model
{
    protected $table = 'patients_allergies';

    protected $fillable = [
        'patient_id',
        'allergen',
        'reaction',
        'severity',
        'date_identified',
    ];

    protected $casts = [
        'date_identified' => 'date',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }
}
