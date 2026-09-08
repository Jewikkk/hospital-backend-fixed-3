<?php

namespace App\Http\Requests\Emr;

use Illuminate\Foundation\Http\FormRequest;

class ImportPatientsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canEditModule('emr') ?? false;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'patients_csv' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ];
    }
}
