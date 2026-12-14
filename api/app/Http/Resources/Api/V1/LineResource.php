<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Line;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Line */
class LineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'section_id' => $this->section_id,
            'operators' => $this->operators,
            'helpers' => $this->helpers,
            'machine_capacity' => $this->machine_capacity,
            'is_active' => $this->is_active,
            'section_name' => $this->section->name,
            'stage_type' => $this->section->stage_type,
            'machines_count' => $this->machines->where('is_active', true)->count(),
            'workers' => $this->workers(),
        ];
    }
}
