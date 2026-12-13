<?php

namespace App\Http\Requests\Api\V1;

use App\Models\BuildingFloor;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBuildingFloorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', BuildingFloor::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var BuildingFloor $floor */
        $floor = $this->route('building_floor');

        return array_map(fn (array $r) => ['sometimes', ...$r], StoreBuildingFloorRequest::fields($floor, $this->input('building_id', $floor->building_id)));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }
}
