<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $material_id
 * @property int|null $colour_id
 * @property int|null $size_id
 * @property string $basis
 * @property string $consumption
 * @property string $wastage_percent
 * @property string $rounding
 * @property bool $by_colour_set
 * @property string|null $notes
 */
#[Fillable(['style_id', 'material_id', 'colour_id', 'size_id', 'basis', 'consumption', 'wastage_percent', 'rounding', 'by_colour_set', 'notes'])]
class StyleBomLine extends Model
{
    use Auditable;

    protected $table = 'style_bom_lines';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['material_id' => 'integer', 'colour_id' => 'integer', 'size_id' => 'integer', 'consumption' => 'decimal:4', 'wastage_percent' => 'decimal:2', 'by_colour_set' => 'boolean'];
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

    /** @return BelongsTo<Size, $this> */
    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }
}
