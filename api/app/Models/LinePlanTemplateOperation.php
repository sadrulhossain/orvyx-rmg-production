<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['line_plan_template_id', 'operation_id', 'sequence', 'name', 'machine_type', 'smv'])]
class LinePlanTemplateOperation extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['line_plan_template_id' => 'integer', 'operation_id' => 'integer', 'sequence' => 'integer', 'smv' => 'decimal:3'];
    }
}
