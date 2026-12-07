<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Style;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Style */
class StyleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'buyer_id' => $this->buyer_id,
            'buyer_name' => $this->buyer->name,
            'garment_type' => $this->garment_type,
            'garment_type_label' => config("process_templates.defaults.{$this->garment_type}.label", $this->garment_type),
            'description' => $this->description,
            'is_active' => $this->is_active,
            'bom_lines' => BomLineResource::collection($this->whenLoaded('bomLines')),
            'documents' => DocumentResource::collection($this->whenLoaded('documents')),
        ];
    }
}
