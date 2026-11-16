<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * User account for the token API. Password, remember token and the
 * two-factor secrets are excluded automatically (User #[Hidden]).
 */
class UserResource extends JsonResource
{
    /**
     * Resolved Role Permission Matrix row for this user's role, embedded on
     * single-user responses (show/create/update) only — the list stays lean
     * and integrators get the matrix once from GET /api/admin/roles.
     *
     * @var array<string, string>|null
     */
    public ?array $permissions = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'emp_id' => $this->emp_id,
            'department' => $this->department,
            'role' => $this->role,
            'user_type' => $this->user_type ?: User::userTypeForRole($this->role),
            'user_type_label' => $this->userTypeLabel(),
            'status' => $this->status,
            'mfa_enabled' => $this->hasEnabledMfa(),
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];

        if ($this->permissions !== null) {
            $data['permissions'] = $this->permissions;
        }

        return $data;
    }
}
