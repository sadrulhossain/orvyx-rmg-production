<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Line;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Line::class) ?? false;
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
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9_.\/-]*$/', Rule::unique('lines', 'code')->ignore($existing?->getKey())],
            'name' => ['required', 'string', 'max:100'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'operators' => ['required', 'integer', 'between:0,1000'],
            'helpers' => ['integer', 'between:0,1000'],
            'machine_capacity' => ['nullable', 'integer', 'between:1,1000'],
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
