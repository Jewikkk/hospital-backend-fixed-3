<?php

namespace App\Observers;

use App\Models\User;
use App\Services\AuditLogger;

class UserObserver extends BaseAuditObserver
{
    protected function module(): string
    {
        return 'Administration';
    }

    protected function describe(object $model): string
    {
        /** @var User $model */
        return "user {$model->name} ({$model->role})";
    }

    protected function context(object $model): array
    {
        /** @var User $model */
        return [
            'id' => $model->getKey(),
            'email' => $model->email,
            'role' => $model->role ?? null,
            'emp_id' => $model->emp_id ?? null,
        ];
    }

    public function updated(object $model): void
    {
        /** @var User $model */
        $changes = $model->getChanges();
        unset($changes['password'], $changes['remember_token']);
        // Role/status changes are privilege-sensitive — escalate severity.
        $severity = isset($changes['role']) || isset($changes['status']) ? 'Warning' : 'Info';
        AuditLogger::log(
            'Updated '.$this->describe($model),
            $this->module(),
            array_merge($this->context($model), ['changed' => array_keys($changes)]),
            $severity
        );
    }
}
