<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One `from` unit equals `factor` `to` units. */
#[Fillable(['from_unit_id', 'to_unit_id', 'factor'])]
class UnitConversion extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['from_unit_id' => 'integer', 'to_unit_id' => 'integer', 'factor' => 'decimal:8'];
    }

    /** @return BelongsTo<Unit, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'from_unit_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'to_unit_id');
    }
}
