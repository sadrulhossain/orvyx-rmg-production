<?php

namespace App\Models\Concerns;

use App\Models\Operator;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An entry made at a shared computer keeps the operator whose PIN was given. */
trait AttributedToOperator
{
    public static function bootAttributedToOperator(): void
    {
        static::creating(function (self $model): void {
            $operator = request()->attributes->get('operator');

            if ($operator instanceof Operator) {
                $model->setAttribute('operator_id', $operator->id);
            }
        });
    }

    /** @return BelongsTo<Operator, $this> */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(Operator::class);
    }
}
