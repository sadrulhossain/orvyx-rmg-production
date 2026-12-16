<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** The buyer's approval of an order. */
class SaveApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('order')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'approval_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'approval_reference' => ['required', 'string', 'max:100'],
            // Who gave it, on the buyer's side.
            'approved_by' => ['required', 'string', 'max:100'],
        ];
    }
}
