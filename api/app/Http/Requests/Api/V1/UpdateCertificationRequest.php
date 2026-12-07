<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Certification;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCertificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Certification::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = StoreCertificationRequest::fields($this->route('certification'));
        // Records store the key, so it never changes.
        unset($rules['code']);

        return array_map(fn (array $r) => ['sometimes', ...$r], $rules);
    }
}
