<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['line_plan_id', 'operation_id', 'sequence', 'name', 'machine_type', 'smv', 'machines_required', 'operators_required', 'station_no'])]
class LinePlanOperation extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['line_plan_id' => 'integer', 'operation_id' => 'integer', 'sequence' => 'integer', 'smv' => 'decimal:3', 'machines_required' => 'integer', 'operators_required' => 'integer', 'station_no' => 'integer'];
    }

    /** @return BelongsTo<LinePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(LinePlan::class, 'line_plan_id');
    }

    /** @return HasMany<MachineAssignment, $this> */
    public function machineAssignments(): HasMany
    {
        return $this->hasMany(MachineAssignment::class);
    }

    /** @return HasMany<OperatorAssignment, $this> */
    public function operatorAssignments(): HasMany
    {
        return $this->hasMany(OperatorAssignment::class);
    }
}
