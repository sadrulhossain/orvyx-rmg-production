<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Colour;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Colour */
class ColourResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'hex' => $this->hex,
            'is_active' => $this->is_active,
        ];
    }
}
