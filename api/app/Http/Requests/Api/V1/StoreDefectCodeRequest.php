<?php

namespace App\Http\Requests\Api\V1;

use App\Models\DefectCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDefectCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', DefectCode::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::fields(null);
    }

    /**
     * Shared with updates.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function fields(?Model $existing): array
    {
        return [
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9_]*$/', Rule::unique('defect_codes', 'code')->ignore($existing?->getKey())],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(array_keys(config('defect_codes.categories')))],
            'severity' => ['required', Rule::in(array_keys(config('defect_codes.severities')))],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtolower(trim($this->input('code')))]);
        }
    }
}
