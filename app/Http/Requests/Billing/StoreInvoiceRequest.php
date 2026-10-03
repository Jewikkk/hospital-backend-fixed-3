<?php

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;

class StoreInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canEditModule('billing') ?? false;
    }

    /**
     * No `status` input.
     *
     * The form used to offer Paid alongside the other three, which let an
     * operator mark a bill settled on the same screen that was inventing its
     * line items - leaving a row that claimed a patient had paid, with
     * paid_amount at 0 and no payment behind it. Invoices are now created as
     * Drafts and their status is derived from what happens to them, never
     * chosen by hand at creation.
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
            // Provenance is echoed back by the edit form so a generated line
            // keeps its link to the EMR record behind it when adjusted by hand.
            'items.*.source_type' => ['nullable', 'string', 'max:40'],
            'items.*.source_id' => ['nullable', 'integer'],
            'items.*.catalog_item_id' => ['nullable', 'integer', 'exists:service_catalog,id'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
