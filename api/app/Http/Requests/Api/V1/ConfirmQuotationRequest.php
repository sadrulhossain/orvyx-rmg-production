<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;

/** The order a confirmed quotation becomes. */
class ConfirmQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ($this->user()?->can('update', $this->route('quotation')) ?? false) && $this->user()->can('create', Order::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $order = StoreOrderRequest::fields(null);

        return [
            'number' => $order['number'],
            'buyer_po' => $order['buyer_po'],
            'order_date' => $order['order_date'],
            'delivery_date' => [...$order['delivery_date'], 'after_or_equal:order_date'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('number'))) {
            $this->merge(['number' => strtoupper(trim($this->input('number')))]);
        }
    }
}
