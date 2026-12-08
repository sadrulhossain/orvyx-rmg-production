<?php

namespace App\Http\Resources\Api\V1;

use App\Models\DefectCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DefectCode */
class DefectCodeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'category' => $this->category,
            'category_label' => config("defect_codes.categories.{$this->category}", $this->category),
            'severity' => $this->severity,
            'severity_label' => config("defect_codes.severities.{$this->severity}", $this->severity),
            'is_active' => $this->is_active,
        ];
    }
}
