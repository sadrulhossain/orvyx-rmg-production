<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Machine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Machine */
class MachineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'machine_type' => $this->machine_type,
            'line_id' => $this->line_id,
            'tag_number' => $this->tag_number,
            'building_floor_id' => $this->building_floor_id,
            'floor_name' => $this->floor ? "{$this->floor->building->code} / {$this->floor->name}" : null,
            'status' => $this->status,
            'status_label' => config("production.machine_statuses.{$this->status}", $this->status),
            'is_active' => $this->is_active,
            'line_code' => $this->line?->code,
        ];
    }
}
