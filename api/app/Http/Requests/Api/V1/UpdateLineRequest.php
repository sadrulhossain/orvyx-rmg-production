<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Line;
use Illuminate\Foundation\Http\FormRequest;

class UpdateLineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Line::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_map(fn (array $r) => ['sometimes', ...$r], StoreLineRequest::fields($this->route('line')));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }
}
