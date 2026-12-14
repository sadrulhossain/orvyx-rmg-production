<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Order::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...self::fields(null),
            'delivery_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:order_date'],
            // The buyer follows the style.
            'style_id' => ['required', 'integer', Rule::exists('styles', 'id')->where('is_active', true)],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function fields(?Order $existing): array
    {
        return [
            'number' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9_.\/-]*$/', Rule::unique('orders', 'number')->ignore($existing?->id)],
            'buyer_po' => ['nullable', 'string', 'max:60'],
            'order_date' => ['required', 'date_format:Y-m-d'],
            'delivery_date' => ['required', 'date_format:Y-m-d'],
            'currency' => ['sometimes', 'string', Rule::in(array_keys(config('orders.currencies')))],
            'exchange_rate' => ['sometimes', 'numeric', 'gt:0', 'lt:1000000', 'decimal:0,6'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'certification_codes' => ['array'],
            'certification_codes.*' => ['string', 'distinct', 'exists:certifications,code'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('number'))) {
            $this->merge(['number' => strtoupper(trim($this->input('number')))]);
        }
    }
}
