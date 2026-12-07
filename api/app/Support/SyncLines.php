<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Makes a parent's child rows equal to the given list. Rows are matched on `$key`, so an unchanged row is left alone
 * and every real change goes through model events into the audit log.
 */
final class SyncLines
{
    /**
     * @param  HasMany<covariant Model, covariant Model>  $relation
     * @param  list<array<string, mixed>>  $lines
     * @param  list<string>  $key
     */
    public static function sync(HasMany $relation, array $lines, array $key): void
    {
        $of = fn (array $values): string => implode('|', array_map(fn (string $k) => (string) ($values[$k] ?? ''), $key));

        DB::transaction(function () use ($relation, $lines, $of): void {
            $existing = $relation->get()->keyBy(fn (Model $m) => $of($m->getAttributes()));

            foreach ($lines as $line) {
                $model = $existing->pull($of($line));

                if ($model === null) {
                    $relation->create($line);
                } else {
                    $model->fill($line)->save();
                }
            }

            $existing->each->delete();
        });
    }
}
