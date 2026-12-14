<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The order quantity, its colours and the size ratio of one batch. The colour and size breakdown follows from them:
 * equal shares by colour unless a quantity is given for each.
 */
class SaveOrderSplitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('order')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:1', 'max:10000000'],
            'colours' => ['required', 'array', 'min:1', 'max:50'],
            'colours.*.colour_id' => ['required', 'integer', 'distinct', 'exists:colours,id'],
            'colours.*.quantity' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'size_ratio' => ['required', 'array', 'min:1'],
            'size_ratio.*.size_id' => ['required', 'integer', 'distinct', 'exists:sizes,id'],
            'size_ratio.*.pieces' => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $pieces = array_sum(array_column((array) $this->input('size_ratio'), 'pieces'));

            if ($pieces !== (int) config('production.batch_size')) {
                $validator->errors()->add('size_ratio', 'The pieces of the ratio must add up to '.config('production.batch_size').', the pieces in a batch.');
            }

            $given = array_filter(array_column((array) $this->input('colours'), 'quantity'), fn ($q) => $q !== null);

            if ($given !== [] && (count($given) !== count((array) $this->input('colours')) || array_sum($given) !== (int) $this->input('quantity'))) {
                $validator->errors()->add('colours', 'Give a quantity for every colour that adds up to the order quantity, or none for equal shares.');
            }
        }];
    }
}
