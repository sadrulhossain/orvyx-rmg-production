<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Style;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreStyleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Style::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::fields(null);
    }

    /** @return array<string, array<int, mixed>> */
    public static function fields(?Style $existing): array
    {
        return [
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9_.\/-]*$/', Rule::unique('styles', 'code')->ignore($existing?->id)],
            'name' => ['required', 'string', 'max:150'],
            'buyer_id' => ['required', 'integer', 'exists:buyers,id'],
            'garment_type' => ['required', Rule::in(array_keys(config('process_templates.defaults')))],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
            'label_main' => ['nullable', 'string', 'max:100'],
            'label_size' => ['nullable', 'string', 'max:100'],
            'label_care' => ['nullable', 'string', 'max:100'],
            'fabric_composition' => ['nullable', 'array', 'max:10'],
            'fabric_composition.*.fibre' => ['required', 'string', 'max:50'],
            'fabric_composition.*.percent' => ['required', 'numeric', 'gt:0', 'max:100'],
            'fabric_quality' => ['nullable', 'string', 'max:100'],
            'fabric_certification' => ['nullable', 'string', 'exists:certifications,code'],
            'supplier_preference' => ['nullable', 'string', 'max:150'],
            'buttons_front' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'buttons_cuff' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'pocket_count' => ['nullable', 'integer', 'min:0', 'max:100'],
            'wash_instruction' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [self::compositionCheck(...)];
    }

    /** The fibres of the fabric add up to 100 percent. */
    public static function compositionCheck(Validator $validator): void
    {
        $rows = $validator->getData()['fabric_composition'] ?? [];

        if (is_array($rows) && $rows !== [] && abs(array_sum(array_map(fn ($r) => (float) ($r['percent'] ?? 0), $rows)) - 100) > 0.001) {
            $validator->errors()->add('fabric_composition', 'The fibre percents must add up to 100.');
        }
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }
}
