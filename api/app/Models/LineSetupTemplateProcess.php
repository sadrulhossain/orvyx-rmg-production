<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['line_setup_template_id', 'sequence', 'process_key', 'name', 'complicated', 'delicate', 'operators', 'machines'])]
class LineSetupTemplateProcess extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sequence' => 'integer', 'complicated' => 'boolean', 'delicate' => 'boolean', 'operators' => 'integer', 'machines' => 'array'];
    }
}
