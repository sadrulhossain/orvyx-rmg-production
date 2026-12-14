<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Material;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Material */
class MaterialResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'material_category_id' => $this->material_category_id,
            'unit_id' => $this->unit_id,
            'purchase_unit_id' => $this->purchase_unit_id,
            'purchase_factor' => $this->purchase_factor,
            'composition' => $this->composition,
            'specification' => $this->specification,
            'wastage_percent' => $this->wastage_percent,
            'is_active' => $this->is_active,
            'category_name' => $this->category->name,
            'unit_code' => $this->unit->code,
        ];
    }
}
