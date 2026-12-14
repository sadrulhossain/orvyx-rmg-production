<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['code', 'name', 'material_category_id', 'unit_id', 'purchase_unit_id', 'purchase_factor', 'composition', 'specification', 'wastage_percent', 'is_active'])]
class Material extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'wastage_percent' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'material_category_id' => 'integer',
            'unit_id' => 'integer',
            'purchase_unit_id' => 'integer',
            'purchase_factor' => 'decimal:4',
            'wastage_percent' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<MaterialCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MaterialCategory::class, 'material_category_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
