<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $material_need_by
 * @property Carbon $cutting_start
 * @property Carbon|null $sewing_start
 * @property Carbon|null $finishing_start
 */
#[Fillable(['order_id', 'batch_size', 'material_need_by', 'cutting_start', 'sewing_start', 'finishing_start'])]
class OrderPlan extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['batch_size' => 'integer', 'material_need_by' => 'date:Y-m-d', 'cutting_start' => 'date:Y-m-d', 'sewing_start' => 'date:Y-m-d', 'finishing_start' => 'date:Y-m-d'];
    }

    /** @return HasMany<PlanMaterial, $this> */
    public function materials(): HasMany
    {
        return $this->hasMany(PlanMaterial::class);
    }
}
