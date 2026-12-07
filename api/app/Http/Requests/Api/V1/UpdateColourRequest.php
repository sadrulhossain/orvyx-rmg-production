<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Colour;
use Illuminate\Foundation\Http\FormRequest;

class UpdateColourRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Colour::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_map(fn (array $r) => ['sometimes', ...$r], StoreColourRequest::fields($this->route('colour')));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }
}
