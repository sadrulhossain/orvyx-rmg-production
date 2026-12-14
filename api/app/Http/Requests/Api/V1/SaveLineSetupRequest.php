<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** One order on one line: dates, target and the machines and operators of each process. */
class SaveLineSetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('line_plans.update') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'line_id' => ['required', 'integer', 'exists:lines,id'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'target_override' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'template_id' => ['nullable', 'integer', 'exists:line_setup_templates,id'],
            'processes' => ['required_without:template_id', 'array', 'max:60'],
            'processes.*.process_key' => ['required', 'string', 'max:40', 'distinct'],
            'processes.*.operators' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'processes.*.delicate' => ['nullable', 'boolean'],
            'processes.*.machines' => ['nullable', 'array', 'max:20'],
            'processes.*.machines.*.machine_type' => ['required', 'string', 'max:60'],
            'processes.*.machines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            // For a change to a saved setup: from when and why (for example a lagging process).
            'effective_from' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
