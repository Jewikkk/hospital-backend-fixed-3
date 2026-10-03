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

            // A schedule that cannot name what to produce is a label, not a job.
            // category and format were added for exactly that reason: the run
            // command has nothing to build without them.
            'category' => ['nullable', 'string', 'max:255'],
            'format' => ['nullable', Rule::in(['PDF', 'CSV', 'Excel', 'pdf', 'csv', 'excel'])],

            'frequency' => ['required', Rule::in(['Daily', 'Weekly', 'Monthly', 'Quarterly', 'daily', 'weekly', 'monthly', 'quarterly'])],
        ];
    }

    /** @return array<string,mixed> */
    public function messages(): array
    {
        return [
            'frequency.in' => 'Choose Daily, Weekly, Monthly or Quarterly.',
        ];
    }
}
