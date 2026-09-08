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
        return [
            'claim_id' => ['required', 'exists:claims,id'],
            'document' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,doc,docx'],
            'document_type' => ['nullable', 'string', 'max:100'],
            'linked_to' => ['nullable', 'string', 'max:50'],
        ];
    }
}
