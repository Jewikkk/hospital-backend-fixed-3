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

    /**
     * Issue #50 Secure Design — department scoping for single-invoice views.
     *
     * - No billing module access: deny.
     * - Full billing access (Billing Officer, Cashier) or full admin
     *   access (System Administrator): all invoices.
     * - Read-only billing access (Nurse, Medical Records Officer, Data
     *   Analyst, …): only invoices in the user's own department. Staff
     *   with no department set keep module-level access (transitional —
     *   assign departments to tighten).
     */
    public function view(User $user, Invoice $invoice): bool
    {
        if (! $user->canAccessModule('billing')) {
            return false;
        }

        if ($user->canEditModule('billing') || $user->canEditModule('admin')) {
            return true;
        }

        $department = trim((string) $user->department);
        if ($department === '') {
            return true;
        }

        return strcasecmp(trim((string) $invoice->department), $department) === 0;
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
