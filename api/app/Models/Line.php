<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'section_id', 'operators', 'helpers', 'machine_capacity', 'is_active'])]
class Line extends Model
{
    use Auditable;

    /** @var array<string, mixed> */
    protected $attributes = ['operators' => 0, 'helpers' => 0, 'is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'section_id' => 'integer',
            'operators' => 'integer',
            'helpers' => 'integer',
            'machine_capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Machine, $this> */
    public function machines(): HasMany
    {
        return $this->hasMany(Machine::class, 'line_id');
    }

    /** @return HasMany<LineAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(LineAllocation::class, 'line_id');
    }

    /** @return HasMany<Lay, $this> */
    public function lays(): HasMany
    {
        return $this->hasMany(Lay::class, 'line_id');
    }

    /**
     * The people who can work at once: an operator needs a machine once the line's machines are registered,
     * a helper does not.
     */
    public function workers(): int
    {
        $machines = $this->machines->where('is_active', true)->count();

        return ($machines > 0 ? min($this->operators, $machines) : $this->operators) + $this->helpers;
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class, 'section_id');
    }
}
