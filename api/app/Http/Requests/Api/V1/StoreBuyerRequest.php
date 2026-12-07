<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Buyer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBuyerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Buyer::class) ?? false;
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
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9_.\/-]*$/', Rule::unique('buyers', 'code')->ignore($existing?->getKey())],
            'name' => ['required', 'string', 'max:150'],
            'country' => ['nullable', 'string', 'max:80'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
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
