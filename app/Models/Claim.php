<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Claim extends Model
{
    protected $fillable = [
        'claim_no',
        'patient_id',
        'insurance_provider',
        'admission_id',
        'date_filed',
        'claim_type',
        'amount_claimed',
        'amount_approved',
        'amount_rejected',
        'status',
        'next_action',
        'date_approved',
        'payment_status',
        'date_paid',
        'rejection_reason',
        'reviewer',
        'appeal_status',
        'days_pending',
    ];

    protected $casts = [
        'date_filed' => 'date',
        'date_approved' => 'date',
        'date_paid' => 'date',
        'amount_claimed' => 'decimal:2',
        'amount_approved' => 'decimal:2',
        'amount_rejected' => 'decimal:2',
    ];

    /**
     * Sensitive review fields stay out of stray toJson() output.
     * API consumers use ClaimResource (which already omits these).
     */
    protected $hidden = [
        'rejection_reason',
        'reviewer',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ClaimDocument::class);
    }
}