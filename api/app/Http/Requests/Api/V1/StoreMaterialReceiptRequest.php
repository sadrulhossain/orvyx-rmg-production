<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMaterialReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('material_readiness.create') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'material_id' => ['required', 'integer', Rule::exists('order_bom_lines', 'material_id')->where('order_id', $this->route('order')->id)],
            'quantity' => ['required', 'numeric', 'gt:0', 'lt:100000000000', 'decimal:0,4'],
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['material_id.exists' => 'The material is not on this order\'s bill of materials.'];
    }
}
