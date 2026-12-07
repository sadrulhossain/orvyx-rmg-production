<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Buyer;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBuyerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Buyer::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_map(fn (array $r) => ['sometimes', ...$r], StoreBuyerRequest::fields($this->route('buyer')));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }
}
