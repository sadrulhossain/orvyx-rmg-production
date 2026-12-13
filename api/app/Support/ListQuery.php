<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/**
 * Server-side search, sorting and filtering for list endpoints:
 * `?search=text`, `?sort=name` or `?sort=-name`, one parameter per filter, and `?all=1` for dropdowns.
 */
final class ListQuery
{
    private const PER_PAGE = 15;

    private const ALL_LIMIT = 1000;

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $search  columns matched by `?search=`
     * @param  list<string>  $sortable  columns allowed in `?sort=`
     * @param  array<string, 'boolean'|'integer'|'string'>  $filters  column => type
     * @return LengthAwarePaginator<int, TModel>|Collection<int, TModel>
     */
    public static function get(Builder $query, Request $request, array $search = [], array $sortable = [], array $filters = [], string $default = 'id'): LengthAwarePaginator|Collection
    {
        $input = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', Rule::in([...$sortable, ...array_map(fn (string $c) => "-{$c}", $sortable)])],
            ...array_map(fn (string $type) => ['nullable', $type], $filters),
        ]);

        $term = trim((string) ($input['search'] ?? ''));

        if ($term !== '' && $search !== []) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(function (Builder $q) use ($search, $like): void {
                foreach ($search as $column) {
                    $q->orWhere($column, 'ilike', $like);
                }
            });
        }

        foreach (array_keys($filters) as $column) {
            if (($input[$column] ?? null) !== null) {
                $query->where($column, $input[$column]);
            }
        }

        $sort = (string) ($input['sort'] ?? $default);
        $query->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc')->orderBy('id');

        return $request->boolean('all') ? $query->limit(self::ALL_LIMIT)->get() : $query->paginate(self::PER_PAGE);
    }
}
