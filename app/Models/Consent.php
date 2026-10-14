<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Consent extends Model
{
    /** Consent captured at portal registration / admission. */
    public const TYPE_TREATMENT = 'Treatment';

    public const TYPE_PORTAL_ACCESS = 'Portal Access';

    public const TYPE_DISCLOSURE = 'Disclosure Authorization';

    protected $fillable = [
        'patient_id',
        'type',
        'privacy_notice_id',
        'notice_version',
        'channel',
        'recorded_by',
        'granted_at',
        'withdrawn_at',
        'withdrawal_reason',
    ];

    protected $casts = [
        'granted_at' => 'datetime',
        'withdrawn_at' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function notice(): BelongsTo
    {
        return $this->belongsTo(PrivacyNotice::class, 'privacy_notice_id');
    }

    public function isWithdrawn(): bool
    {
        return $this->withdrawn_at !== null;
    }
}
