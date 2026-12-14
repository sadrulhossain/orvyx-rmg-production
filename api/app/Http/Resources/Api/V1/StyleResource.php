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
            'label_main' => $this->label_main,
            'label_size' => $this->label_size,
            'label_care' => $this->label_care,
            'fabric_composition' => $this->fabric_composition ?? [],
            'fabric_quality' => $this->fabric_quality,
            'fabric_certification' => $this->fabric_certification,
            'supplier_preference' => $this->supplier_preference,
            'buttons_front' => $this->buttons_front,
            'buttons_cuff' => $this->buttons_cuff,
            'pocket_count' => $this->pocket_count,
            'wash_instruction' => $this->wash_instruction,
            'bom_lines' => BomLineResource::collection($this->whenLoaded('bomLines')),
            'documents' => DocumentResource::collection($this->whenLoaded('documents')),
        ];
    }
}
