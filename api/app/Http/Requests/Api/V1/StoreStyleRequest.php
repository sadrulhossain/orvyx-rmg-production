<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Style;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }
}
