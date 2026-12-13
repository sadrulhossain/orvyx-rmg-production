<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One order set up on one line for one stage, with its own copy of the operations.
 *
 * @property Carbon $start_date
 * @property Carbon $end_date
 */
#[Fillable(['order_id', 'line_id', 'stage_key', 'hourly_target', 'efficiency_percent', 'start_date', 'end_date', 'notes'])]
class LinePlan extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['order_id' => 'integer', 'line_id' => 'integer', 'hourly_target' => 'integer', 'efficiency_percent' => 'decimal:2', 'start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Line, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(Line::class);
    }

    /** @return HasMany<LinePlanOperation, $this> */
    public function operations(): HasMany
    {
        return $this->hasMany(LinePlanOperation::class)->orderBy('sequence')->orderBy('id');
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
