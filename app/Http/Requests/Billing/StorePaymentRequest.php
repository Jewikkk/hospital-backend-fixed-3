<?php

namespace App\Http\Requests\Billing;

use App\Services\BillingSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends FormRequest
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
            'invoice_id' => ['nullable', 'exists:invoices,id'],
            'apply_to' => ['nullable', Rule::in(['selected', 'all_open', 'advance'])],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            // Constrained so a payment cannot be filed under an insurer or a
            // specific provider, which belong in payer.
            'payment_method' => ['required', Rule::in(BillingSettings::paymentMethods())],
            // Free text: the payer follows the claim's insurance_provider, so
            // any insurer name has to be accepted here.
            'payer' => ['nullable', 'string', 'max:255'],
            'amount_paid' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'status' => ['nullable', Rule::in(['Completed', 'Pending', 'Refunded'])],
        ];
    }
}
