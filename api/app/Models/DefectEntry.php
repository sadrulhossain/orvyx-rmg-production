<?php

namespace App\Models;

use App\Models\Concerns\AttributedToOperator;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['order_id', 'stage_key', 'line_id', 'bundle_id', 'defect_code', 'severity', 'operation_id', 'operator_ref', 'quantity', 'action', 'reject_grade', 'work_date', 'hour', 'user_id', 'piece_numbers'])]
class DefectEntry extends Model
{
    use AttributedToOperator, Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'line_id' => 'integer',
            'quantity' => 'integer',
            'hour' => 'integer',
            'work_date' => 'date:Y-m-d',
            'piece_numbers' => 'array',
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

    /** @return HasMany<ReworkJob, $this> */
    public function reworkJobs(): HasMany
    {
        return $this->hasMany(ReworkJob::class);
    }

    /** @return HasMany<StageCount, $this> */
    public function counts(): HasMany
    {
        return $this->hasMany(StageCount::class);
    }
}
