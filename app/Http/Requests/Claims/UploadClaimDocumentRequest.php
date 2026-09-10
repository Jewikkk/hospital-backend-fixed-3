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
        // Max upload size comes from System Settings > Documents (MB -> KB).
        try {
            $maxMb = (int) \App\Models\Setting::where('setting_key', 'max_file_size')->value('setting_value');
        } catch (\Throwable $e) {
            $maxMb = 0;
        }
        if (! in_array($maxMb, [5, 10, 25, 50], true)) {
            $maxMb = 10;
        }

        return [
            'claim_id' => ['required', 'exists:claims,id'],
            'document' => ['required', 'file', 'max:' . ($maxMb * 1024), 'mimes:pdf,jpg,jpeg,png,doc,docx'],
            'document_type' => ['nullable', 'string', 'max:100'],
            'linked_to' => ['nullable', 'string', 'max:50'],
        ];
    }
}
