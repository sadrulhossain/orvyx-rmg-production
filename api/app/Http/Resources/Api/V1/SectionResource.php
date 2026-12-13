<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Section;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Section */
class SectionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'stage_type' => $this->stage_type,
            'building_floor_id' => $this->building_floor_id,
            'is_active' => $this->is_active,
            'stage_type_label' => config("process_templates.stage_types.{$this->stage_type}", $this->stage_type),
        ];
    }
}
