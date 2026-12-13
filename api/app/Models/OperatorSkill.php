<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** How well an operator does an operation: a level from config('production.skill_levels'). */
#[Fillable(['operator_id', 'operation_id', 'level'])]
class OperatorSkill extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['operator_id' => 'integer', 'operation_id' => 'integer', 'level' => 'integer'];
    }
}
