<?php

namespace App\Services;

use App\Jobs\PushUserToFleet;
use App\Models\User;
use Throwable;

/**
 * One entry point for "a HIMS user changed — tell Fleet Management".
 *
 * Callers (web + API controllers) dispatch AFTER their transaction commits,
 * exactly like the Core HR push. A scheduling failure is audited but never
 * breaks the admin action: the account change stands on its own.
 */
class FleetSyncDispatcher
{
    public function created(User $user, ?User $actor = null, ?string $requestId = null): void
    {
        $this->dispatch($user, 'created', $actor, $requestId);
    }

    public function updated(User $user, ?User $actor = null): void
    {
        $this->dispatch($user, 'updated', $actor);
    }

    public function statusChanged(User $user, ?User $actor = null): void
    {
        $this->dispatch($user, 'status', $actor);
    }

    public function archived(User $user, ?User $actor = null): void
    {
        $this->dispatch($user, 'archived', $actor);
    }

    public function restored(User $user, ?User $actor = null): void
    {
        $this->dispatch($user, 'restored', $actor);
    }

    private function dispatch(User $user, string $event, ?User $actor, ?string $requestId = null): void
    {
        try {
            PushUserToFleet::dispatch($user->id, $event, $actor?->id, $requestId, $actor?->name ?? null);
        } catch (Throwable $e) {
            AuditLogger::log(
                "Fleet Management sync could not be scheduled for {$user->name} ({$user->emp_id})",
                'Administration',
                ['user_id' => $user->id, 'event' => $event, 'error' => $e->getMessage()],
                'Critical', 'Failed'
            );
        }
    }
}
