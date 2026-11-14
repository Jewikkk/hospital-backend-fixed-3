<?php

namespace App\Http\Requests\Admin;

use App\Http\Controllers\Admin\AdminController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canEditModule('admin') ?? false;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        $userId = $this->route('user')?->id ?? $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'emp_id' => ['required', 'string', 'max:50', Rule::unique('users', 'emp_id')->ignore($userId)],
            'department' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in(AdminController::assignableRoles())],
        ];
    }
}
