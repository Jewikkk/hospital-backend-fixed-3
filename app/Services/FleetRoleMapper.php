<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserAccountRequest;

/**
 * Translates between HIMS's ten hospital roles and the six LOG2 roles.
 *
 * The maps live in config/fleet.php so the teams can agree a change
 * without a code deploy. A manually created HIMS role with no entry is
 * NEVER synced — that is the guard that keeps clinicians out of the fleet
 * system. Fleet-origin accounts are the one exception: they carry the
 * originally requested fleet role (see requestedFleetRole()).
 */
class FleetRoleMapper
{
    /** The LOG2 role for a HIMS role, or null when that account is HIMS-only. */
    public function forHimsRole(?string $role): ?string
    {
        if ($role === null || $role === '') {
            return null;
        }

        /** @var array<string,string> $map */
        $map = config('fleet.role_map', []);

        return $map[$role] ?? null;
    }

    public function isSynced(User $user): bool
    {
        return $this->forHimsRole($user->role) !== null;
    }

    /**
     * Advisory HIMS role for a pulled LOG2 account. The administrator always
     * makes the real choice in Review & Create; unmapped LOG2 roles stay null.
     */
    public function forFleetRole(?string $role): ?string
    {
        if ($role === null || $role === '') {
            return null;
        }

        /** @var array<string,string> $map */
        $map = config('fleet.inbound_role_map', []);

        return $map[strtolower(trim($role))] ?? null;
    }

    /**
     * The fleet role originally requested for a fleet-origin account, taken
     * from the linked account-request payload. LOG2 roles such as `driver`
     * have no HIMS equivalent and must NOT become HIMS roles (they would
     * have no permission-matrix entry); instead the requested fleet role is
     * adopted only in the outbound LOG2 payload, while the HIMS role stays
     * whatever the administrator picked in Review & Create.
     *
     * Allowlist-guarded against config('fleet.fleet_roles') — an arbitrary
     * string in a partner payload is never trusted verbatim.
     */
    public function requestedFleetRole(User $user): ?string
    {
        $request = UserAccountRequest::where('converted_user_id', $user->id)
            ->where('source', 'fleet')
            ->latest('id')
            ->first();

        $payload = $request?->payload;
        if (! is_array($payload)) {
            return null;
        }

        $role = strtolower(trim((string) ($payload['role'] ?? $payload['suggested_role'] ?? '')));
        if ($role === '') {
            return null;
        }

        /** @var list<string> $allowed */
        $allowed = config('fleet.fleet_roles', []);

        return in_array($role, $allowed, true) ? $role : null;
    }
}
