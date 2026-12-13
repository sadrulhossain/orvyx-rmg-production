<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['line_plan_id', 'line_plan_operation_id', 'operator_id'])]
class OperatorAssignment extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['line_plan_id' => 'integer', 'line_plan_operation_id' => 'integer', 'operator_id' => 'integer'];
    }

    /** @return BelongsTo<Operator, $this> */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }

    /** @return BelongsTo<LinePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(LinePlan::class, 'line_plan_id');
    }
}
