<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Opaque, metadata-only clinical document on an external (partner) encounter.
 *
 * Only references + status cross the boundary. No clinical narrative, no file
 * bytes, no patient identity. `document_ref` is unique per (partner) and is
 * what PatientCare keys on; reuse against another encounter is a conflict.
 */
class IntegrationClinicalDocument extends Model
{
    public const PARTNER = 'emrs';

    public const STATUS_AVAILABLE = 'AVAILABLE';

    public const STATUS_RECEIVED = 'RECEIVED';

    public const STATUS_REJECTED = 'REJECTED';

    /** Statuses PatientCare accepts on first record; no transition graph. */
    public const STATUSES = [
        self::STATUS_AVAILABLE,
        self::STATUS_RECEIVED,
        self::STATUS_REJECTED,
    ];

    /** Opaque-reference shape enforced by the partner receiver. */
    public const REFERENCE_PATTERN = '/^[A-Za-z0-9._:-]+$/';

    public const ENCOUNTER_REF_MAX = 64;

    public const DOCUMENT_REF_MAX = 191;

    protected $fillable = [
        'partner', 'encounter_id', 'encounter_ref', 'document_ref', 'status', 'source',
    ];

    public function encounter(): BelongsTo
    {
        return $this->belongsTo(IntegrationEncounter::class, 'encounter_id');
    }
}
