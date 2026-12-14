<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Style;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateStyleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', Style::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_map(fn (array $r) => ['sometimes', ...$r], StoreStyleRequest::fields($this->route('style')));
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [StoreStyleRequest::compositionCheck(...), function (Validator $validator): void {
            $style = $this->route('style');

            if ($this->has('buyer_id') && (int) $this->input('buyer_id') !== $style->buyer_id && $style->orders()->exists()) {
                $validator->errors()->add('buyer_id', 'The style has orders, so its buyer cannot change.');
            }

            if ($this->has('garment_type') && $this->input('garment_type') !== $style->garment_type && $style->operations()->exists()) {
                $validator->errors()->add('garment_type', 'The style has an operation breakdown, so its garment type cannot change.');
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }
}
