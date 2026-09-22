<?php

namespace App\Observers;

use App\Services\AuditLogger;

/**
 * Base observer: CRUD coverage so a missed controller log call can never
 * silently skip the audit trail. Business events (approve/void/restore)
 * stay as explicit AuditLogger calls in controllers.
 */
abstract class BaseAuditObserver
{
    abstract protected function module(): string;

    abstract protected function describe(object $model): string;

    /** @return array<string,mixed> */
    protected function context(object $model): array
    {
        return ['id' => $model->getKey()];
    }

    public function created(object $model): void
    {
        AuditLogger::log('Created '.$this->describe($model), $this->module(), $this->context($model));
    }

    public function updated(object $model): void
    {
        $dirty = method_exists($model, 'getChanges') ? $model->getChanges() : [];
        // Never log password hashes or remember tokens.
        unset($dirty['password'], $dirty['remember_token']);
        AuditLogger::log('Updated '.$this->describe($model), $this->module(), array_merge(
            $this->context($model),
            ['changed' => array_keys($dirty)]
        ));
    }

    public function deleted(object $model): void
    {
        // SoftDeletes fires `deleted` on archive; forceDelete also fires
        // `forceDeleted` — distinguish so the audit trail states exactly
        // what happened (archive is reversible, force-delete is not).
        $verb = method_exists($model, 'isForceDeleting') && $model->isForceDeleting()
            ? 'Permanently deleted'
            : 'Archived';

        AuditLogger::log($verb.' '.$this->describe($model), $this->module(), $this->context($model), 'Warning');
    }

    public function restored(object $model): void
    {
        AuditLogger::log('Restored '.$this->describe($model), $this->module(), $this->context($model));
    }
}
