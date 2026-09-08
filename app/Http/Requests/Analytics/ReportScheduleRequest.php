<?php

namespace App\Http\Requests\Analytics;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportScheduleRequest extends FormRequest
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
            'frequency' => ['required', Rule::in(['Daily', 'Weekly', 'Monthly', 'Quarterly', 'daily', 'weekly', 'monthly', 'quarterly'])],
        ];
    }
}
