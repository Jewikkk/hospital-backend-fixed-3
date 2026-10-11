<?php

namespace App\Services;

use App\Models\ArchiveEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes the three records every archive transition produces:
 *
 *   1. display columns on the record itself (who archived/restored it and
 *      why — what the Archive Center prints),
 *   2. an append-only ArchiveEvent row (the per-record history, so repeat
 *      cycles never overwrite each other),
 *   3. the activity_logs audit row (the compliance trail).
 *
 * Display columns are stamped with saveQuietly(): the archive/restore
 * itself already fired the model observer, and stamping through a normal
 * save would log a second misleading "Updated" audit row.
 */
final class ArchiveEvents
{
    /**
     * @param  string  $type  patient|invoice|draft|claim|schedule|user
     * @param  string  $action  one of ArchiveEvent::ACTION_* constants
     */
    public static function record(
        Model $record,
        string $type,
        string $module,
        string $action,
        ?string $reason,
        ?User $actor,
        ?string $recordRef = null,
    ): ArchiveEvent {
        $actorName = $actor?->name ?? $actor?->email ?? 'System';
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        if (in_array($action, [ArchiveEvent::ACTION_ARCHIVE, ArchiveEvent::ACTION_DISCARD], true)) {
            $record->forceFill([
                'archived_by' => $actorName,
                'archive_reason' => $reason,
                'restored_at' => null,
                'restored_by' => null,
                'restore_reason' => null,
            ])->saveQuietly();
        } elseif ($action === ArchiveEvent::ACTION_RESTORE) {
            $record->forceFill([
                'restored_at' => now(),
                'restored_by' => $actorName,
                'restore_reason' => $reason,
            ])->saveQuietly();
        }

        $event = ArchiveEvent::create([
            'record_type' => $type,
            'record_id' => $record->getKey(),
            'record_ref' => $recordRef,
            'module' => $module,
            'action' => $action,
            'reason' => $reason,
            'actor_id' => $actor?->id,
            'actor_name' => $actorName,
        ]);

        $verb = match ($action) {
            ArchiveEvent::ACTION_ARCHIVE => 'Archived',
            ArchiveEvent::ACTION_RESTORE => 'Restored',
            ArchiveEvent::ACTION_DISCARD => 'Discarded draft',
            ArchiveEvent::ACTION_FORCE_DELETE => 'Permanently deleted',
            default => ucfirst($action),
        };

        AuditLogger::log(
            "{$verb} {$type}".($recordRef ? " {$recordRef}" : '').($reason ? " (reason: {$reason})" : ''),
            $module,
            [
                'record_type' => $type,
                'record_id' => $record->getKey(),
                'record_ref' => $recordRef,
                'action' => $action,
                'reason' => $reason,
            ],
            $action === ArchiveEvent::ACTION_RESTORE ? 'Info' : 'Warning',
            'Success',
            $actor
        );

        return $event;
    }
}
