<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'stage_key', 'hourly_target', 'efficiency_percent'])]
class LinePlanTemplate extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hourly_target' => 'integer', 'efficiency_percent' => 'decimal:2'];
    }

    /** @return HasMany<LinePlanTemplateOperation, $this> */
    public function operations(): HasMany
    {
        return $this->hasMany(LinePlanTemplateOperation::class)->orderBy('sequence')->orderBy('id');
    }
}
