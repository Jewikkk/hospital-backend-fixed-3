<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientFamilyHistory extends Model
{
    protected $table = 'patients_family_history';

    protected $fillable = [
        'patient_id',
        'condition',
        'relation',
        'family_member',
        'notes',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }
}
