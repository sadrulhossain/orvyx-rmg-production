<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'stage_type', 'machine_type', 'smv', 'is_active'])]
class Operation extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'smv' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<OperationBreakdown, $this> */
    public function breakdowns(): HasMany
    {
        return $this->hasMany(OperationBreakdown::class, 'operation_id');
    }
}
