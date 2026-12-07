<?php

namespace App\Http\Requests\Api\V1;

use App\Services\ProcessTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveBreakdownRequest extends FormRequest
{
    /** Standard times belong to whoever keeps the operations. */
    public function authorize(): bool
    {
        return $this->user()?->can('operations.update') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $stages = array_column(app(ProcessTemplates::class)->stages((string) $this->route('style')?->garment_type), 'key');

        return [
            'lines' => ['present', 'array', 'max:300'],
            'lines.*.operation_id' => ['required', 'integer', 'exists:operations,id'],
            'lines.*.stage_key' => ['required', Rule::in($stages)],
            'lines.*.smv' => ['nullable', 'numeric', 'gt:0', 'lt:1000', 'decimal:0,3'],
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $pairs = array_map(fn ($l) => ($l['stage_key'] ?? '').'|'.($l['operation_id'] ?? ''), (array) $this->input('lines'));

            if (count($pairs) !== count(array_unique($pairs))) {
                $validator->errors()->add('lines', 'An operation may appear only once in a stage.');
            }
        }];
    }
}
