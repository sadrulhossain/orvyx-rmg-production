<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('style') ?? $this->route('order')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $types = implode(',', config('orders.document_extensions'));

        return [
            'kind' => ['required', Rule::in(array_keys(config('orders.document_kinds')))],
            // Both the name and the content must be of an accepted type.
            'file' => ['required', 'file', "extensions:{$types}", "mimes:{$types}", 'max:'.config('uploads.max_mb') * 1024],
        ];
    }
}
