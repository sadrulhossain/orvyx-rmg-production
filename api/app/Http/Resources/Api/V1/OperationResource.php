<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Operation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Operation */
class OperationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'stage_type' => $this->stage_type,
            'machine_type' => $this->machine_type,
            'smv' => $this->smv,
            'is_active' => $this->is_active,
        ];
    }
}
