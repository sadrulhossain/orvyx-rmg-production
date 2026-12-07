<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Document */
class DocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'kind_label' => config("orders.document_kinds.{$this->kind}", $this->kind),
            'name' => $this->original_name,
            'size' => $this->size,
            'created_at' => $this->created_at,
        ];
    }
}
