<?php

namespace App\Csv;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** What one resource looks like as a CSV file. Rows are matched on the `code` column. */
abstract class CsvSheet
{
    /** File name without the extension. */
    abstract public function name(): string;

    /** @return list<string> header, in export order */
    abstract public function columns(): array;

    /** @return Builder<covariant Model> */
    abstract public function query(): Builder;

    /** @return list<string|int|null> one value per column */
    abstract public function export(Model $model): array;

    /**
     * Model attributes for the cells of one row; only the columns present in the file are given.
     *
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    abstract public function attributes(array $row): array;

    /** @return array<string, mixed> the same rules the create form uses */
    abstract public function rules(?Model $existing): array;

    /** @return array<string, string> */
    public function messages(): array
    {
        return [];
    }

    /**
     * Cells as attributes: empty becomes null, except for columns that keep their default when empty.
     *
     * @param  array<string, string>  $row
     * @param  list<string>  $columns
     * @param  list<string>  $keepWhenEmpty
     * @return array<string, mixed>
     */
    protected function plain(array $row, array $columns, array $keepWhenEmpty = []): array
    {
        $attributes = [];

        foreach ($columns as $column) {
            if (! array_key_exists($column, $row) || ($row[$column] === '' && in_array($column, $keepWhenEmpty, true))) {
                continue;
            }

            $value = $row[$column] === '' ? null : $row[$column];
            $attributes[$column] = $column === 'is_active' ? $this->boolean($value) : $value;
        }

        return $attributes;
    }

    private function boolean(?string $value): mixed
    {
        return match (strtolower((string) $value)) {
            '1', 'yes', 'true' => true,
            '0', 'no', 'false' => false,
            default => $value,
        };
    }
}
