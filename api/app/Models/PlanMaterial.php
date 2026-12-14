<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['order_plan_id', 'material_id', 'required_quantity', 'raw_quantity', 'rounding_loss', 'purchase_quantity', 'purchase_unit_id', 'inputs'])]
class PlanMaterial extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['material_id' => 'integer', 'required_quantity' => 'decimal:4', 'raw_quantity' => 'decimal:4', 'rounding_loss' => 'decimal:4', 'purchase_quantity' => 'decimal:4', 'inputs' => 'array'];
    }

    /** @return BelongsTo<Material, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
