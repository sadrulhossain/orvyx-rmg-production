<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SavePackingRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('order')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'method' => ['required', Rule::in(array_keys(config('orders.packing_methods')))],
            'pieces_per_carton' => ['required', 'integer', 'min:1', 'max:10000'],
            'size_ratio' => [Rule::excludeIf(in_array($this->input('method'), ['solid', 'batches'], true)), 'required', 'array', 'min:1'],
            'size_ratio.*.size_id' => ['required', 'integer', 'distinct', 'exists:sizes,id'],
            'size_ratio.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'instructions' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || in_array($this->input('method'), ['solid', 'batches'], true)) {
                return;
            }

            $total = array_sum(array_column((array) $this->input('size_ratio'), 'quantity'));

            if ((int) $this->input('pieces_per_carton') % $total !== 0) {
                $validator->errors()->add('pieces_per_carton', "Must be a whole number of ratio sets ({$total} pieces each).");
            }
        }];
    }
}
