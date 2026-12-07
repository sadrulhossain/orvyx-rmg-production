<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** The whole colour and size breakdown of an order. */
class SaveOrderLinesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('order')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'lines' => ['present', 'array', 'max:1000'],
            'lines.*.colour_id' => ['required', 'integer', 'exists:colours,id'],
            'lines.*.size_id' => ['required', 'integer', 'exists:sizes,id'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $pairs = array_map(fn ($l) => ($l['colour_id'] ?? '').'|'.($l['size_id'] ?? ''), (array) $this->input('lines'));

            if (count($pairs) !== count(array_unique($pairs))) {
                $validator->errors()->add('lines', 'A colour and size may appear only once.');
            }
        }];
    }
}
