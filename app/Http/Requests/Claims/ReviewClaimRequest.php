<?php

namespace App\Http\Requests\Claims;

use Illuminate\Foundation\Http\FormRequest;

class ReviewClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canEditModule('claims') ?? false;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        // Shared bounds for approve/reject/return. Controllers pick the
        // subset they need via validated('field').
        return [
            'amount_approved' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'amount_rejected' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'rejection_reason' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->sometimes('rejection_reason', 'required', function ($input) {
            return ($this->route()->getActionMethod() ?? '') === 'reject';
        });
    }
}
