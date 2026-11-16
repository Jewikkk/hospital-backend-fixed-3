<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Read-only catalog of the Role Permission Matrix (Security &
 * Administration > Users & Roles) for integrating clients. Roles are fixed
 * in code (User::PERMISSIONS) — there is no roles table to mutate, so this
 * endpoint only ever reads.
 */
class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        $roles = collect(User::PERMISSIONS)->map(fn (array $permissions, string $role): array => [
            'role' => $role,
            // Unassigned exists for self-registered accounts awaiting review;
            // it is never a choice on the assignment screens.
            'assignable' => $role !== 'Unassigned',
            'user_type' => $role === 'Unassigned' ? null : User::userTypeForRole($role),
            'user_type_label' => $role === 'Unassigned'
                ? null
                : (User::USER_TYPES[User::userTypeForRole($role)] ?? null),
            'permissions' => $permissions,
        ])->values();

        return response()->json(['data' => $roles]);
    }
}
