<?php

namespace App\Http\Resources\Api\V1;

use App\Models\StyleBomLine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A line of a style or of an order: both tables have the same columns.
 *
 * @mixin StyleBomLine
 */
class BomLineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'material_id' => $this->material_id,
            'material_code' => $this->material->code,
            'material_name' => $this->material->name,
            'unit_code' => $this->material->unit->code,
            'colour_id' => $this->colour_id,
            'size_id' => $this->size_id,
            'basis' => $this->basis,
            'consumption' => $this->consumption,
            'wastage_percent' => $this->wastage_percent,
            'rounding' => $this->rounding,
            'by_colour_set' => $this->by_colour_set,
            'notes' => $this->notes,
        ];
    }
}
