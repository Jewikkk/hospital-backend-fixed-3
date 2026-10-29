<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A data-subject request (access, correction, copy).
 *
 * target_on is an INTERNAL working target computed from the
 * SAS-configured dsr_target_days at filing time. It is distinct from any
 * statutory deadline and must never be presented as one; the DPO owns the
 * legal interpretation.
 */
class DataSubjectRequest extends Model
{
    public const TYPE_ACCESS = 'Access';

    public const TYPE_CORRECTION = 'Correction';

    public const TYPE_COPY = 'Copy';

    public const STATUS_SUBMITTED = 'Submitted';

    public const STATUS_IN_REVIEW = 'In Review';

    public const STATUS_RESOLVED = 'Resolved';

    public const STATUS_REJECTED = 'Rejected';

    public const STATUS_WITHDRAWN = 'Withdrawn';

    public const STATUSES = [
        self::STATUS_SUBMITTED,
        self::STATUS_IN_REVIEW,
        self::STATUS_RESOLVED,
        self::STATUS_REJECTED,
        self::STATUS_WITHDRAWN,
    ];

    protected $fillable = [
        'patient_id',
        'filed_by_account_id',
        'filed_by_name',
        'type',
        'details',
        'related_type',
        'related_id',
        'related_label',
        'status',
        'assigned_officer_id',
        'assigned_officer_name',
        'received_on',
        'target_on',
        'resolution',
        'resolved_at',
    ];

    protected $casts = [
        'received_on' => 'date',
        'target_on' => 'date',
        'resolved_at' => 'datetime',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_SUBMITTED, self::STATUS_IN_REVIEW], true);
    }

    public function isOverdueTarget(): bool
    {
        return $this->isOpen()
            && $this->target_on !== null
            && $this->target_on->startOfDay()->lt(now()->startOfDay());
    }
}
