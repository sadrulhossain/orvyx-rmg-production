<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $code
 * @property string $name
 * @property string $pin_hash
 * @property bool $is_active
 * @property int $failed_attempts
 * @property Carbon|null $locked_until
 */
#[Fillable(['code', 'name', 'pin_hash', 'is_active', 'failed_attempts', 'locked_until'])]
#[Hidden(['pin_hash'])]
class Operator extends Model
{
    use Auditable;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'failed_attempts' => 'integer', 'locked_until' => 'datetime'];
    }
}
