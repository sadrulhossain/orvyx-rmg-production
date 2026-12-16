<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Order;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Order::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_map(fn (array $r) => ['sometimes', ...$r], StoreOrderRequest::fields($this->route('order')));
    }

    /**
     * What can change depends on how far the order has gone.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $order = $this->route('order');

            if (! $order->isOpen()) {
                $validator->errors()->add('order', 'A closed or cancelled order cannot be changed.');

                return;
            }

            if ($order->unit_price !== null && (($this->has('currency') && $this->input('currency') !== $order->currency)
                || (is_numeric($this->input('exchange_rate')) && ! BigDecimal::of((string) $this->input('exchange_rate'))->isEqualTo($order->exchange_rate)))) {
                $validator->errors()->add('currency', 'The currency and rate are fixed by the quotation.');
            }

            $ordered = (string) $this->input('order_date', $order->order_date->format('Y-m-d'));

            if ((string) $this->input('delivery_date', $order->delivery_date->format('Y-m-d')) < $ordered) {
                $validator->errors()->add('delivery_date', 'The delivery date cannot be before the order date.');
            }

            if ($this->has('number') && $this->input('number') !== $order->number && $order->status !== 'draft') {
                $validator->errors()->add('number', 'The number is fixed once the order is confirmed.');
            }

            if ($this->has('certification_codes') && ! $order->isEditable()) {
                $current = $order->certifications()->pluck('certification_code')->sort()->values()->all();
                $wanted = collect((array) $this->input('certification_codes'))->sort()->values()->all();

                if ($current !== $wanted) {
                    $validator->errors()->add('certification_codes', 'Certification needs are fixed once the order is planned.');
                }
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('number'))) {
            $this->merge(['number' => strtoupper(trim($this->input('number')))]);
        }
    }
}
