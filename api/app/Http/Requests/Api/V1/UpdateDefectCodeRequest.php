<?php

namespace App\Http\Requests\Api\V1;

use App\Models\DefectCode;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDefectCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', DefectCode::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = StoreDefectCodeRequest::fields($this->route('defect_code'));
        // Records store the key, so it never changes.
        unset($rules['code']);

        return array_map(fn (array $r) => ['sometimes', ...$r], $rules);
    }
}
