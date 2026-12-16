<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Section;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveLayRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = $this->route('lay') === null ? 'cutting.create' : 'cutting.update';

        return $this->user()?->can($ability) ?? false;
    }

    /**
     * The fabric, colour and sizes must be the order's own.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $order = $this->route('order') ?? $this->route('lay')->order;
        $on = fn (string $table, string $column) => Rule::exists($table, $column)->where('order_id', $order->id);

        return [
            // The cutting table.
            'line_id' => ['required', 'integer', Rule::exists('lines', 'id')->where('is_active', true)->whereIn('section_id', Section::query()->where('stage_type', 'cutting')->pluck('id')->all())],
            // Left out: marker length x plies.
            'fabric_cut' => ['nullable', 'numeric', 'gt:0', 'lt:1000000000', 'decimal:0,4'],
            'material_id' => ['required', 'integer', $on('order_bom_lines', 'material_id')],
            'colour_id' => ['required', 'integer', $on('order_lines', 'colour_id')],
            'ratio' => ['required', 'array', 'min:1', 'max:30'],
            'ratio.*.size_id' => ['required', 'integer', 'distinct', $on('order_lines', 'size_id')],
            'ratio.*.pieces' => ['required', 'integer', 'min:1', 'max:100'],
            'marker_length' => ['required', 'numeric', 'gt:0', 'lt:1000000', 'decimal:0,3'],
            'marker_efficiency' => ['nullable', 'numeric', 'between:1,100', 'decimal:0,2'],
            'lay_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
            'rolls' => ['required', 'array', 'min:1', 'max:200'],
            'rolls.*.roll_number' => ['required', 'string', 'max:40', 'distinct'],
            'rolls.*.shade_lot' => ['required', 'string', 'max:40'],
            'rolls.*.plies' => ['required', 'integer', 'min:1', 'max:1000'],
            'rolls.*.fabric_used' => ['required', 'numeric', 'gt:0', 'lt:1000000000', 'decimal:0,4'],
        ];
    }

    /**
     * No more can be cut than was taken off the rolls.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $used = BigDecimal::zero();

            foreach ((array) $this->input('rolls') as $roll) {
                $used = $used->plus((string) $roll['fabric_used']);
            }

            if (BigDecimal::of($this->fabricCut())->isGreaterThan($used)) {
                $validator->errors()->add('fabric_cut', "The fabric cut ({$this->fabricCut()}) cannot be more than the fabric used ({$used}).");
            }
        }];
    }

    public function fabricCut(): string
    {
        return (string) ($this->input('fabric_cut') ?? BigDecimal::of((string) $this->input('marker_length'))
            ->multipliedBy((int) array_sum(array_column((array) $this->input('rolls'), 'plies'))));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'material_id.exists' => 'Choose a material on this order.',
            'colour_id.exists' => 'Choose a colour of this order.',
            'ratio.*.size_id.exists' => 'The order does not have this size.',
        ];
    }
}
