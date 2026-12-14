<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'garment_type'])]
class LineSetupTemplate extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [];
    }

    /** @return HasMany<LineSetupTemplateProcess, $this> */
    public function processes(): HasMany
    {
        return $this->hasMany(LineSetupTemplateProcess::class)->orderBy('sequence')->orderBy('id');
    }
}
