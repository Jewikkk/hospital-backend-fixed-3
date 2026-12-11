<?php

namespace App\Services;

use App\Models\User;

/**
 * Translates between HIMS roles and HR3 roles.
 *
 * The maps live in config/hr3.php so the teams can agree a change without
 * a code deploy. A HIMS role with no entry is NEVER synced — that is the
 * guard that keeps hospital-only accounts out of the HR3 system.
 */
class Hr3RoleMapper
{
    /** The HR3 role for a HIMS role, or null when that account is HIMS-only. */
    public function forHimsRole(?string $role): ?string
    {
        if ($role === null || $role === '') {
            return null;
        }

        /** @var array<string,string> $map */
        $map = config('hr3.role_map', []);

        return $map[$role] ?? null;
    }

    public function isSynced(User $user): bool
    {
        return $this->forHimsRole($user->role) !== null;
    }

    /**
     * Advisory HIMS role for a pulled HR3 account. The administrator always
     * makes the real choice in Review & Create; unmapped HR3 roles stay null.
     */
    public function forHr3Role(?string $role): ?string
    {
        if ($role === null || $role === '') {
            return null;
        }

        /** @var array<string,string> $map */
        $map = config('hr3.inbound_role_map', []);

        return $map[strtolower(trim($role))] ?? null;
    }
}
