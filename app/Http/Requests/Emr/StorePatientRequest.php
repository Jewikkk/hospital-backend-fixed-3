<?php

namespace App\Http\Requests\Emr;

use Illuminate\Foundation\Http\FormRequest;

class StorePatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canEditModule('emr') ?? false;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            // before:today already rejected today, but the date input let the
            // user pick it, so the control offered a value the rule refused.
            'birth_date' => ['required', 'date', 'before:today'],
            // gender / blood_type / status accept free text. They were the only
            // enumerated fields in the EMR without the combo-select escape
            // every other one uses, so a patient whose gender was not
            // Male/Female/Other could not be registered at all. The suggested
            // values are still offered; they are suggestions, not a whitelist.
            'gender' => ['required', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            // The split address supersedes the single `address` input. The
            // column is kept for existing rows but is no longer written.
            'address_street' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:255'],
            'address_province' => ['nullable', 'string', 'max:255'],
            'blood_type' => ['nullable', 'string', 'max:255'],
            'emergency_contact' => ['nullable', 'string', 'max:30'],
            'emergency_contact_name' => ['nullable', 'string', 'max:255'],
            'emergency_contact_relationship' => ['nullable', 'string', 'max:100'],
            'philhealth_no' => ['nullable', 'string', 'max:50'],
            'philsys_no' => ['nullable', 'string', 'max:50'],
            'insurance_provider_id' => ['nullable', 'integer', 'exists:insurance_providers,id'],
            'insurance_package_id' => ['nullable', 'integer', 'exists:insurance_packages,id'],
            'policy_no' => ['nullable', 'string', 'max:100'],
            'primary_care_program' => ['nullable', 'string', 'max:100'],
            // Reused rather than duplicated: patient_social_histories already
            // holds these and Patient Records already surfaces them.
            'occupation' => ['nullable', 'string', 'max:255'],
            'marital_status' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Normalise the combo-select escape before validation sees it.
     *
     * The Other path submits a free-text input while the select still holds
     * the literal "__other" sentinel, so the field arrives twice. Either the
     * free text (preferred) or the sentinel wins.
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach ($this->comboFields() as $field) {
            $value = $this->input($field);

            if ($value !== '__other') {
                continue;
            }

            $typed = trim((string) $this->input("{$field}_other"));

            if ($typed === '') {
                // Selecting Other and typing nothing must fail the field's own
                // rule rather than storing the sentinel.
                $merge[$field] = null;

                continue;
            }

            $merge[$field] = $typed;
        }

        // Empty select values arrive as '', which is not a valid integer FK.
        // Normalise before validation so "no provider" stores NULL.
        foreach (['insurance_provider_id', 'insurance_package_id'] as $field) {
            if ($this->input($field) === '') {
                $merge[$field] = null;
            }
        }

        // Blank optional text is stored as NULL, not an empty string, so the
        // analytics programme filter does not get a phantom "tagged" cohort.
        foreach (['policy_no', 'primary_care_program'] as $field) {
            $value = $this->input($field);
            if (is_string($value) && trim($value) === '') {
                $merge[$field] = null;
            }
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * Fields rendered as a select with the "Other (please specify)" escape.
     *
     * @return list<string>
     */
    private function comboFields(): array
    {
        return [
            'gender',
            'blood_type',
            'status',
            'address_city',
            'address_province',
            'emergency_contact_relationship',
            'marital_status',
        ];
    }
}
