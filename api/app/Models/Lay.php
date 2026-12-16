<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $lay_date
 * @property list<array{size_id: int, pieces: int}> $ratio
 */
#[Fillable(['order_id', 'number', 'line_id', 'material_id', 'colour_id', 'ratio', 'marker_length', 'marker_efficiency', 'fabric_cut', 'status', 'lay_date', 'notes'])]
class Lay extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['number' => 'integer', 'line_id' => 'integer', 'material_id' => 'integer', 'colour_id' => 'integer', 'ratio' => 'array', 'marker_length' => 'decimal:3', 'marker_efficiency' => 'decimal:2', 'fabric_cut' => 'decimal:4', 'lay_date' => 'date:Y-m-d'];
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

    /** @return BelongsTo<Material, $this> */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /** @return BelongsTo<Colour, $this> */
    public function colour(): BelongsTo
    {
        return $this->belongsTo(Colour::class);
    }

    /** @return HasMany<LayRoll, $this> */
    public function rolls(): HasMany
    {
        return $this->hasMany(LayRoll::class);
    }

    /** @return HasMany<Bundle, $this> */
    public function bundles(): HasMany
    {
        return $this->hasMany(Bundle::class);
    }
}
