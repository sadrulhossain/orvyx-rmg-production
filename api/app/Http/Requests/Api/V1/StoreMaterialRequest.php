<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Material;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StoreMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Material::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::fields(null);
    }

    /**
     * Shared with updates and the CSV import.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function fields(?Model $existing): array
    {
        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9_.\/-]*$/', Rule::unique('materials', 'code')->ignore($existing?->getKey())],
            'name' => ['required', 'string', 'max:150'],
            'material_category_id' => ['required', 'integer', 'exists:material_categories,id'],
            'unit_id' => ['required', 'integer', 'exists:units,id', function (string $attribute, mixed $value, Closure $fail) use ($existing): void {
                if ($existing === null || (int) $value === (int) $existing->getAttribute('unit_id')) {
                    return;
                }

                if (DB::table('style_bom_lines')->where('material_id', $existing->getKey())->exists()
                    || DB::table('order_bom_lines')->where('material_id', $existing->getKey())->exists()) {
                    $fail('The material is on a bill of materials, so its unit cannot change.');
                }
            }],
            'purchase_unit_id' => ['nullable', 'integer', 'exists:units,id', 'required_with:purchase_factor'],
            'purchase_factor' => ['nullable', 'numeric', 'gt:0', 'lt:1000000000', 'decimal:0,4', 'required_with:purchase_unit_id'],
            'composition' => ['nullable', 'string', 'max:150'],
            'specification' => ['nullable', 'string', 'max:500'],
            'wastage_percent' => ['numeric', 'between:0,100', 'decimal:0,2'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }
}
