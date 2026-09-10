<?php

namespace App\Http\Requests\Claims;

use Illuminate\Foundation\Http\FormRequest;

class UploadClaimDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canEditModule('claims') ?? false;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        // Size + types come from System Settings > Documents (types are
        // intersected with a safe whitelist so junk config can't open up
        // executable uploads).
        $mimes = \App\Services\MaintenanceSettings::allowedExtensions();

        return [
            'claim_id' => ['required', 'exists:claims,id'],
            'document' => ['required', 'file', 'max:' . \App\Services\MaintenanceSettings::maxUploadKb(), 'mimes:' . implode(',', $mimes)],
            'document_type' => ['nullable', 'string', 'max:100'],
            'linked_to' => ['nullable', 'string', 'max:50'],
        ];
    }
}
