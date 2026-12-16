<?php

namespace App\Models;

use App\Models\Concerns\AttributedToOperator;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $work_date
 */
#[Fillable(['order_id', 'stage_key', 'line_id', 'bundle_id', 'work_date', 'hour', 'quantity_in', 'quantity_out', 'quantity_rejected', 'quantity_reworked', 'defect_entry_id', 'outsourced_job_id', 'qc_check_id', 'carton_id', 'user_id'])]
class StageCount extends Model
{
    use AttributedToOperator, Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'line_id' => 'integer',
            'hour' => 'integer',
            'work_date' => 'date:Y-m-d',
            'quantity_in' => 'integer',
            'quantity_out' => 'integer',
            'quantity_rejected' => 'integer',
            'quantity_reworked' => 'integer',
        ];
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

    /** @return BelongsTo<Bundle, $this> */
    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class);
    }
}
