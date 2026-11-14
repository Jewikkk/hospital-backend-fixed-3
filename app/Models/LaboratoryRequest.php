<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LaboratoryRequest extends Model
{
    protected $fillable = [
        'request_no',
        'patient_id',
        'admission_id',
        'test_type',
        'department',
        'requested_by',
        'priority',
        'status',
        'date_requested',
    ];

    protected $casts = [
        'date_requested' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function results(): HasMany
    {
        return $this->hasMany(LaboratoryResult::class, 'request_id');
    }
}
