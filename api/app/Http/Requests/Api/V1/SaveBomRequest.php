<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The whole bill of materials of a style or an order. */
class SaveBomRequest extends FormRequest
{
    public function authorize(): bool
    {
        $owner = $this->route('style') ?? $this->route('order');

        return $this->user()?->can('update', $owner) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'lines' => ['present', 'array', 'max:200'],
            'lines.*.material_id' => ['required', 'integer', 'exists:materials,id'],
            'lines.*.colour_id' => ['nullable', 'integer', 'exists:colours,id'],
            'lines.*.size_id' => ['nullable', 'integer', 'exists:sizes,id'],
            'lines.*.basis' => ['nullable', Rule::in(array_keys(config('orders.bom_bases')))],
            'lines.*.rounding' => ['nullable', Rule::in(array_keys(config('orders.roundings')))],
            'lines.*.by_colour_set' => ['nullable', 'boolean'],
            'lines.*.consumption' => ['required', 'numeric', 'gt:0', 'lt:1000000000', 'decimal:0,4'],
            // Left out: the material's own wastage applies.
            'lines.*.wastage_percent' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,2'],
            'lines.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $seen = [];

            foreach ((array) $this->input('lines') as $i => $line) {
                $key = ($line['material_id'] ?? '').'|'.($line['colour_id'] ?? '').'|'.($line['size_id'] ?? '');

                if (isset($seen[$key])) {
                    $validator->errors()->add("lines.{$i}.material_id", 'This material, colour and size is already listed.');
                }

                $seen[$key] = true;
            }
        }];
    }
}
