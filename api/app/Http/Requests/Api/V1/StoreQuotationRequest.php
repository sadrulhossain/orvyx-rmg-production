<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Quotation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Quotation::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...self::fields(null),
            // The buyer follows the style.
            'style_id' => ['required', 'integer', Rule::exists('styles', 'id')->where('is_active', true)],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function fields(?Quotation $existing): array
    {
        return [
            'number' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9_.\/-]*$/', Rule::unique('quotations', 'number')->ignore($existing?->id)],
            'currency' => ['sometimes', 'string', Rule::in(array_keys(config('orders.currencies')))],
            'exchange_rate' => ['required_unless:currency,BDT', 'numeric', 'gt:0', 'lt:1000000', 'decimal:0,6'],
            'order_quantity' => ['required', 'integer', 'min:1', 'max:10000000'],
            'production_days' => ['required', 'integer', 'min:1', 'max:1000'],
            'total_lines' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'lines_required' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'machines_per_line' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'normal_rate' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('number'))) {
            $this->merge(['number' => strtoupper(trim($this->input('number')))]);
        }
    }
}
