<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ActivityLog extends Model
{
    protected $fillable = [
        'logged_at',
        'user',
        'user_id',
        'action',
        'module',
        'details',
        'ip_address',
        'device',
        'severity',
        'status',
        'request_id',
        'hash_chain',
    ];

    protected $casts = [
        'logged_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Server-side timestamp + tamper-evident hash chain. The chain
        // links each row to the previous hash so silent edits/deletes
        // break verification (see AuditPurgeCommand::verifyChain).
        static::creating(function (ActivityLog $log): void {
            if (empty($log->logged_at)) {
                $log->logged_at = now();
            }
            if (empty($log->request_id)) {
                $log->request_id = (string) Str::uuid();
            }
            try {
                $prev = static::orderByDesc('id')->value('hash_chain') ?? 'GENESIS';
                $log->hash_chain = hash('sha256', implode('|', [
                    $prev,
                    (string) $log->logged_at,
                    (string) ($log->user_id ?? $log->user),
                    (string) $log->action,
                    (string) ($log->details ?? ''),
                ]));
            } catch (\Throwable) {
                $log->hash_chain = hash('sha256', (string) $log->action.microtime(true));
            }
        });

        // Hard-block deletes at the ORM layer. A MySQL BEFORE DELETE
        // trigger (migration) enforces the same rule for raw SQL.
        // Only the audit:purge command may delete, via forceDeleteQuietly.
        static::deleting(function (ActivityLog $log): bool {
            if (app()->runningInConsole() && defined('AUDIT_PURGE_ALLOW_DELETE')) {
                return true;
            }

            return false;
        });
    }
}
