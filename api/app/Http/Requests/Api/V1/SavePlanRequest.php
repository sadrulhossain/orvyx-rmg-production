<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SavePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = $this->route('order')->plan()->exists() ? 'order_plans.update' : 'order_plans.create';

        return $this->user()?->can($ability) ?? false;
    }

    /**
     * Key dates run in order and end by the delivery date.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $by = 'before_or_equal:'.$this->route('order')?->delivery_date->format('Y-m-d');

        return [
            'batch_size' => ['required', 'integer', 'min:1', 'max:1000'],
            'material_need_by' => ['required', 'date_format:Y-m-d', $by],
            'cutting_start' => ['required', 'date_format:Y-m-d', 'after_or_equal:material_need_by', $by],
            'sewing_start' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:cutting_start', $by],
            'finishing_start' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:cutting_start', ...($this->filled('sewing_start') ? ['after_or_equal:sewing_start'] : []), $by],
        ];
    }
}
