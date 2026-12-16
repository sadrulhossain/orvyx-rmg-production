<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Good pieces = checked - defective.
 *
 * @property int $order_id
 * @property string $stage_key
 * @property int|null $line_id
 * @property Carbon $work_date
 * @property int $checked
 * @property int $defective
 */
#[Fillable(['order_id', 'stage_key', 'line_id', 'work_date', 'checked', 'defective', 'user_id'])]
class QcCheck extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['order_id' => 'integer', 'line_id' => 'integer', 'work_date' => 'date:Y-m-d', 'checked' => 'integer', 'defective' => 'integer'];
    }

    /** @return HasMany<QcDefect, $this> */
    public function defects(): HasMany
    {
        return $this->hasMany(QcDefect::class);
    }

    /** @return BelongsTo<Line, $this> */
    public function line(): BelongsTo
    {
        return $this->belongsTo(Line::class);
    }
}
