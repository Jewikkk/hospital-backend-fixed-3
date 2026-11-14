<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prescription extends Model
{
    protected $fillable = [
        'rx_no',
        'patient_id',
        'admission_id',
        'prescribed_by',
        'date_prescribed',
        'priority',
        'status',
    ];

    protected $casts = [
        'date_prescribed' => 'date',
    ];

    protected $hidden = [
        'patient_id',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PrescriptionItem::class);
    }
}
