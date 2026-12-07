<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Size;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSizeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Size::class) ?? false;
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
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9_.\/-]*$/', Rule::unique('sizes', 'code')->ignore($existing?->getKey())],
            'name' => ['required', 'string', 'max:60'],
            'sort_order' => ['integer', 'between:0,10000'],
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
