<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Machine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMachineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Machine::class) ?? false;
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
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9_.\/-]*$/', Rule::unique('machines', 'code')->ignore($existing?->getKey())],
            'name' => ['required', 'string', 'max:100'],
            'machine_type' => ['nullable', 'string', 'max:60'],
            'line_id' => ['nullable', 'integer', 'exists:lines,id'],
            'tag_number' => ['nullable', 'string', 'max:40', Rule::unique('machines', 'tag_number')->ignore($existing?->getKey())],
            'building_floor_id' => ['nullable', 'integer', 'exists:building_floors,id'],
            'status' => ['sometimes', Rule::in(array_keys(config('production.machine_statuses')))],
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
