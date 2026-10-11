<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row per archive lifecycle transition (archive, restore, discard,
 * force-delete). Append-only: repeated archive/restore cycles add rows
 * rather than overwriting the record's archived_by/archive_reason
 * columns, so the full history survives.
 *
 * The activity_logs row written alongside each transition is the audit
 * trail; this table is the per-record history behind the Archive Center.
 */
class ArchiveEvent extends Model
{
    public const ACTION_ARCHIVE = 'archive';

    public const ACTION_RESTORE = 'restore';

    public const ACTION_DISCARD = 'discard';

    public const ACTION_FORCE_DELETE = 'force_delete';

    protected $fillable = [
        'record_type',
        'record_id',
        'record_ref',
        'module',
        'action',
        'reason',
        'actor_id',
        'actor_name',
    ];
}
