<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

/**
 * Issue #50 Phase 1 — object-level authorization skeleton for billing.
 *
 * Phase 2 (#50 close-out): department + care-team scoping. READ roles are
 * scoped to their department OR their care-team (admission.attending_physician
 * matching user.name). FULL billing/admin bypass. Lists must use
 * scopeViewable() so they match detail checks (see BillingController).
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
     * Apply READ scoping to a list query so lists match detail policy.
     * FULL billing/admin: no filter. READ: department match OR care-team
     * (admission.attending_physician = user.name).
     */
    public static function scopeViewable(\Illuminate\Database\Eloquent\Builder $query, User $user): \Illuminate\Database\Eloquent\Builder
    {
        if ($user->canEditModule('billing') || $user->canEditModule('admin')) {
            return $query;
        }

        $department = trim((string) $user->department);
        $userName = trim((string) $user->name);

        return $query->where(function ($q) use ($department, $userName) {
            if ($department !== '') {
                $q->where('invoices.department', $department);
            }
            if ($userName !== '') {
                $q->orWhereHas('admission', function ($a) use ($userName) {
                    $a->whereRaw('LOWER(TRIM(attending_physician)) = ?', [mb_strtolower(trim($userName))]);
                });
            }
            // No department and no name match: match nothing (fail closed).
            if ($department === '' && $userName === '') {
                $q->whereRaw('1 = 0');
            }
        });
    }

    /**
     * Issue #50 Secure Design — department + care-team scoping for single-invoice views.
     *
     * - No billing module access: deny.
     * - Full billing access (Billing Officer, Cashier) or full admin
     *   access (System Administrator): all invoices.
     * - Read-only billing access (Nurse, Medical Records Officer, Data
     *   Analyst, …): only invoices in the user's own department OR where
     *   the user is the attending physician on the linked admission.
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
        if ($department !== '' && strcasecmp(trim((string) $invoice->department), $department) === 0) {
            return true;
        }

        // Care-team: attending physician on the linked admission.
        $userName = trim((string) $user->name);
        if ($userName !== '') {
            $invoice->loadMissing('admission');
            $attending = trim((string) ($invoice->admission?->attending_physician ?? ''));
            if ($attending !== '' && strcasecmp($attending, $userName) === 0) {
                return true;
            }
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->canEditModule('billing');
    }

    public function update(User $user, Invoice $invoice): bool
    {
        // Object-level writes stay FULL-only; department/care-team do not
        // grant edit. Signature includes Invoice so Gate::authorize('update')
        // resolves correctly (previously dead policy for writes).
        return $user->canEditModule('billing');
    }
}
