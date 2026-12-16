<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $garment_type
 * @property string $kind
 * @property string $subject
 * @property string $value
 */
#[Fillable(['garment_type', 'kind', 'subject', 'value'])]
class PlannerValue extends Model
{
    use Auditable;
}
