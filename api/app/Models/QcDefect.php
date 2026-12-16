<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $qc_check_id
 * @property string $process_key
 * @property int $quantity
 * @property int $reworked
 * @property int $recovered
 * @property int $scrapped
 * @property QcCheck $check
 */
#[Fillable(['qc_check_id', 'process_key', 'quantity', 'reworked', 'recovered', 'scrapped'])]
class QcDefect extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = ['reworked' => 0, 'recovered' => 0, 'scrapped' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['qc_check_id' => 'integer', 'quantity' => 'integer', 'reworked' => 'integer', 'recovered' => 'integer', 'scrapped' => 'integer'];
    }

    public function open(): int
    {
        return $this->quantity - $this->reworked - $this->recovered - $this->scrapped;
    }

    /** @return BelongsTo<QcCheck, $this> */
    public function check(): BelongsTo
    {
        return $this->belongsTo(QcCheck::class, 'qc_check_id');
    }

    /** @return HasMany<FaultyPart, $this> */
    public function parts(): HasMany
    {
        return $this->hasMany(FaultyPart::class);
    }
}
