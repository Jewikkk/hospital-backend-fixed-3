<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientLifestyle extends Model
{
    protected $fillable = [
        'patient_id',
        'smoking_status',
        'alcohol_use',
        'exercise',
        'diet',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }
}
