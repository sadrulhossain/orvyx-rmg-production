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
            'is_active' => $this->is_active,
            'line_code' => $this->line?->code,
        ];
    }
}
