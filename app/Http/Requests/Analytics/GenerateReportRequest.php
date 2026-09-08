<?php

namespace App\Http\Requests\Analytics;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canEditModule('analytics') ?? false;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'report_name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:255'],
            'date_range' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'format' => ['nullable', Rule::in(['PDF', 'Excel', 'CSV', 'pdf', 'excel', 'csv'])],
        ];
    }
}
