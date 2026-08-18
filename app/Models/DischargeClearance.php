<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DischargeClearance extends Model
{
    protected $fillable = [
        'patient_id',
        'admission_id',
        'room',
        'bed',
        'attending_physician',
        'discharge_date',
        'progress',
        'status',
        'last_updated',
    ];

    protected $casts = [
        'discharge_date' => 'date',
        'last_updated' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }
}