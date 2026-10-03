<?php

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;

class UpdateInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canEditModule('billing') ?? false;
    }

    /**
     * No `status` input.
     *
     * Only drafts reach this request (updateInvoice refuses anything already
     * finalized), and a draft's status is not the operator's to set - it becomes
     * a receivable when it is finalized, and only then.
     *
     * @return array<string,mixed>
     */
    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'exists:patients,id'],
            'admission_id' => ['nullable', 'exists:admissions,id'],
            'department' => ['required', 'string', 'max:255'],
            'invoice_date' => ['required', 'date', 'before_or_equal:today'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'items.*.source_type' => ['nullable', 'string', 'max:40'],
            'items.*.source_id' => ['nullable', 'integer'],
            'items.*.catalog_item_id' => ['nullable', 'integer', 'exists:service_catalog,id'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
