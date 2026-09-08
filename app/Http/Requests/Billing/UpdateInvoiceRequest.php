<?php

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canEditModule('billing') ?? false;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'exists:patients,id'],
            'admission_id' => ['nullable', 'exists:admissions,id'],
            'department' => ['required', 'string', 'max:255'],
            'invoice_date' => ['required', 'date', 'before_or_equal:today'],
            'status' => ['required', Rule::in(['Paid', 'Partially Paid', 'Unpaid', 'Overdue'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
        ];
    }
}
