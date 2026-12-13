<?php

namespace App\Http\Requests\Api\V1;

use App\Models\BuildingFloor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBuildingFloorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', BuildingFloor::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::fields(null, $this->input('building_id'));
    }

    /** @return array<string, array<int, mixed>> */
    public static function fields(?Model $existing, mixed $buildingId): array
    {
        return [
            'building_id' => ['required', 'integer', 'exists:buildings,id'],
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9_.\/-]*$/', Rule::unique('building_floors', 'code')->where('building_id', $buildingId)->ignore($existing?->getKey())],
            'name' => ['required', 'string', 'max:100'],
            'is_active' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }
}
