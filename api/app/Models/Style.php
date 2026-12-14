<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'buyer_id', 'garment_type', 'description', 'is_active', 'label_main', 'label_size', 'label_care', 'fabric_composition', 'fabric_quality', 'fabric_certification', 'supplier_preference', 'buttons_front', 'buttons_cuff', 'pocket_count', 'wash_instruction'])]
class Style extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['buyer_id' => 'integer', 'is_active' => 'boolean', 'fabric_composition' => 'array'];
    }

    /** @return HasMany<OperationBreakdown, $this> */
    public function operations(): HasMany
    {
        return $this->hasMany(OperationBreakdown::class);
    }

    /** @return BelongsTo<Buyer, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    /** @return HasMany<StyleBomLine, $this> */
    public function bomLines(): HasMany
    {
        return $this->hasMany(StyleBomLine::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<Document, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }
}
