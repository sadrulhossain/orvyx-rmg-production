<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** The cost sheet of one batch, and the colour and size breakdown of the quantity. */
class SaveQuotationSheetRequest extends FormRequest
{
    private const MONEY = ['numeric', 'min:0', 'lt:1000000000', 'decimal:0,4'];

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('quotation')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'goods' => ['present', 'array', 'max:200'],
            'goods.*.material_id' => ['nullable', 'integer', 'exists:materials,id'],
            'goods.*.description' => ['required', 'string', 'max:150'],
            'goods.*.unit_label' => ['nullable', 'string', 'max:20'],
            'goods.*.quantity' => ['required', 'numeric', 'gt:0', 'lt:1000000', 'decimal:0,4'],
            'goods.*.unit_price' => ['required', 'numeric', 'min:0', 'lt:1000000', 'decimal:0,4'],
            'lumps' => ['present', 'array', 'max:50'],
            'lumps.*.description' => ['required', 'string', 'max:150'],
            'lumps.*.amount' => ['required', ...self::MONEY],
            'costs' => ['present', 'array:'.implode(',', array_keys(config('quotations.cost_heads')))],
            'costs.*' => ['nullable', ...self::MONEY],
            'profit_amount' => ['nullable', 'prohibits:profit_percent', ...self::MONEY],
            'profit_percent' => ['nullable', 'numeric', 'between:0,1000', 'decimal:0,2'],
            'colours' => ['present', 'array', 'max:50'],
            'colours.*.colour_id' => ['required', 'integer', 'distinct', 'exists:colours,id'],
            'colours.*.quantity' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'size_ratio' => ['present', 'array'],
            'size_ratio.*.size_id' => ['required', 'integer', 'distinct', 'exists:sizes,id'],
            'size_ratio.*.pieces' => ['required', 'integer', 'min:1', 'max:1000'],
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $ratio = (array) $this->input('size_ratio');
            $batch = (int) config('production.batch_size');

            if ($ratio !== [] && array_sum(array_column($ratio, 'pieces')) !== $batch) {
                $validator->errors()->add('size_ratio', "The pieces of the ratio must add up to {$batch}, the pieces in a batch.");
            }

            $colours = (array) $this->input('colours');
            $given = array_filter(array_column($colours, 'quantity'), fn ($q) => $q !== null);

            if ($given !== [] && (count($given) !== count($colours) || array_sum($given) !== $this->route('quotation')->order_quantity)) {
                $validator->errors()->add('colours', 'Give a quantity for every colour that adds up to the order quantity, or none for equal shares.');
            }
        }];
    }
}
