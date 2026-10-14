<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Staff-only privacy incident register.
 *
 * Investigation notes, scope detail and evidence never leave SAS: what a
 * patient may see travels exclusively through approved
 * PatientNotification rows addressed to them. Notification decisions stay
 * human — nothing here auto-files with any regulator.
 */
class PrivacyIncident extends Model
{
    public const STATUS_OPEN = 'Open';

    public const STATUS_INVESTIGATING = 'Investigating';

    public const STATUS_CONTAINED = 'Contained';

    public const STATUS_RESOLVED = 'Resolved';

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_INVESTIGATING,
        self::STATUS_CONTAINED,
        self::STATUS_RESOLVED,
    ];

    public const NOTIFICATION_NOT_REQUIRED = 'Not required';

    public const NOTIFICATION_PENDING_REVIEW = 'Pending review';

    public const NOTIFICATION_SENT = 'Sent';

    public const NOTIFICATION_STATUSES = [
        self::NOTIFICATION_NOT_REQUIRED,
        self::NOTIFICATION_PENDING_REVIEW,
        self::NOTIFICATION_SENT,
    ];

    protected $fillable = [
        'title',
        'details',
        'discovered_at',
        'affected_data',
        'severity',
        'assessment',
        'status',
        'assigned_officer_id',
        'assigned_officer_name',
        'notification_due_at',
        'notification_status',
        'actions_taken',
        'reported_by',
    ];

    protected $casts = [
        'discovered_at' => 'datetime',
        'notification_due_at' => 'datetime',
    ];

    public function notifications(): HasMany
    {
        return $this->hasMany(PatientNotification::class);
    }

    public function isNotificationOverdue(): bool
    {
        return $this->notification_status === self::NOTIFICATION_PENDING_REVIEW
            && $this->notification_due_at !== null
            && $this->notification_due_at->lt(now());
    }
}
