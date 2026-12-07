<?php

namespace App\Http\Requests\Api\V1;

use App\Models\UnitConversion;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreUnitConversionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', UnitConversion::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from_unit_id' => ['required', 'integer', 'exists:units,id'],
            'to_unit_id' => ['required', 'integer', 'exists:units,id', 'different:from_unit_id'],
            'factor' => ['required', 'numeric', 'gt:0', 'lt:10000000000', 'decimal:0,8'],
        ];
    }

    /**
     * A pair is stored once, in one direction: the other direction is its inverse.
     *
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $pair = [(int) $this->input('from_unit_id'), (int) $this->input('to_unit_id')];
            $existing = $this->route('unit_conversion');

            $taken = UnitConversion::query()
                ->whereIn('from_unit_id', $pair)
                ->whereIn('to_unit_id', $pair)
                ->when($existing, fn ($q) => $q->whereKeyNot($existing->getKey()))
                ->exists();

            if ($taken) {
                $validator->errors()->add('to_unit_id', 'A conversion between these two units already exists.');
            }
        }];
    }
}
