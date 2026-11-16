<?php

namespace App\Http\Requests\Admin;

use App\Http\Controllers\Admin\AdminController;
use App\Services\PasswordPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canEditModule('admin') ?? false;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'emp_id' => ['required', 'string', 'max:50', 'unique:users,emp_id'],
            'department' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in(AdminController::assignableRoles())],
            'password' => PasswordPolicy::rules(),
            // Set by the Users & Roles sidebar card when the form was opened
            // from a partner (SPRS/IBMS) account request; empty on normal
            // manual entries. Must still be Pending — converted/dismissed
            // requests can't be linked again.
            'account_request_id' => [
                'nullable', 'integer',
                Rule::exists('user_account_requests', 'id')->where(
                    fn ($query) => $query->where('status', 'Pending')
                ),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'account_request_id.exists' => 'The linked account request is no longer pending.',
        ];
    }
}
