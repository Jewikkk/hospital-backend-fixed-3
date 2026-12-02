<?php

namespace App\Services;

use App\Models\User;

/**
 * Translates between HIMS's ten hospital roles and the seven LOG1 roles.
 *
 * The maps live in config/supplychain.php so the teams can agree a change
 * without a code deploy. A HIMS role with no entry is NEVER synced — that is
 * the guard that keeps clinicians out of the supply-chain system.
 */
class SupplyChainRoleMapper
{
    /** The LOG1 role for a HIMS role, or null when that account is HIMS-only. */
    public function forHimsRole(?string $role): ?string
    {
        if ($role === null || $role === '') {
            return null;
        }

        /** @var array<string,string> $map */
        $map = config('supplychain.role_map', []);

        return $map[$role] ?? null;
    }

    public function isSynced(User $user): bool
    {
        return $this->forHimsRole($user->role) !== null;
    }

    /**
     * Advisory HIMS role for a pulled LOG1 account. The administrator always
     * makes the real choice in Review & Create; unmapped LOG1 roles stay null.
     */
    public function forLog1Role(?string $role): ?string
    {
        if ($role === null || $role === '') {
            return null;
        }

        /** @var array<string,string> $map */
        $map = config('supplychain.inbound_role_map', []);

        return $map[strtolower(trim($role))] ?? null;
    }
}
