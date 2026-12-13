<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $start_date
 * @property Carbon $end_date
 */
#[Fillable(['line_plan_id', 'line_plan_operation_id', 'machine_id', 'start_date', 'end_date'])]
class MachineAssignment extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['line_plan_id' => 'integer', 'line_plan_operation_id' => 'integer', 'machine_id' => 'integer', 'start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d'];
    }

    /** @return BelongsTo<Machine, $this> */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    /** @return BelongsTo<LinePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(LinePlan::class, 'line_plan_id');
    }
}
