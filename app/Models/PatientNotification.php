<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The only incident-derived row a patient may ever see.
 *
 * Approved + addressed to exactly one patient + carries only the
 * notification title/body. No investigation notes, no other patients, no
 * evidence — those stay on the staff-only PrivacyIncident row.
 */
class PatientNotification extends Model
{
    public const STATUS_DRAFT = 'Draft';

    public const STATUS_APPROVED = 'Approved';

    public const STATUS_WITHDRAWN = 'Withdrawn';

    protected $fillable = [
        'privacy_incident_id',
        'patient_id',
        'title',
        'body',
        'status',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
    ];

    public function incident(): BelongsTo
    {
        return $this->belongsTo(PrivacyIncident::class, 'privacy_incident_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function isVisibleToPatient(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }
}
