<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

/**
 * Issue #50 Phase 1 — object-level authorization skeleton for billing.
 *
 * Current enforcement is module-level (role permission matrix via
 * User::canAccessModule / canEditModule); these policy methods centralize
 * that check so Phase 2 department/care-team scoping has a single place
 * to extend without touching every controller.
 *
 * Laravel auto-discovers this policy by naming convention
 * (App\Policies\InvoicePolicy for App\Models\Invoice) — no registration
 * in a service provider required.
 */
class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canAccessModule('billing');
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->canAccessModule('billing');
    }

    public function create(User $user): bool
    {
        return $user->canEditModule('billing');
    }

    public function update(User $user): bool
    {
        return $user->canEditModule('billing');
    }
}
