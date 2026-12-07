<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveProcessTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('process_templates.update') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'stages' => ['required', 'array', 'min:1', 'max:60'],
            'stages.*.key' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/', 'distinct'],
            'stages.*.label' => ['required', 'string', 'max:100'],
            'stages.*.type' => ['required', Rule::in(array_keys(config('process_templates.stage_types')))],
            'stages.*.after' => ['present', 'array'],
            'stages.*.after.*' => ['string'],
            'stages.*.rework_to' => ['nullable', 'string'],
            'stages.*.optional' => ['boolean'],
            'stages.*.outsourceable' => ['boolean'],
        ];
    }

    /**
     * A stage may only follow, or send rework to, a stage listed before it, so the network cannot loop.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        abort_unless(config()->has('process_templates.defaults.'.$this->route('garmentType')), 404);

        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $earlier = [];

            foreach ($this->input('stages') as $i => $stage) {
                if (array_diff($stage['after'], $earlier) !== []) {
                    $validator->errors()->add("stages.{$i}.after", "{$stage['label']} can only follow stages listed above it.");
                }

                if (($stage['rework_to'] ?? null) !== null && ! in_array($stage['rework_to'], $earlier, true)) {
                    $validator->errors()->add("stages.{$i}.rework_to", "{$stage['label']} can only send rework to a stage listed above it.");
                }

                $earlier[] = $stage['key'];
            }
        }];
    }
}
