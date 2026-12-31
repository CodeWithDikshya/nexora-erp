<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Server-side search, filters, sorting and pagination from a fixed list of allowed columns. */
final class ListQuery
{
    /**
     * @param  list<string>  $search  columns, or relation.column
     * @param  list<string>  $sort
     * @param  list<string>  $filter
     */
    public static function paginate(Builder $query, Request $request, array $search = [], array $sort = [], array $filter = [], string $default = '-id', ?string $dateColumn = null): LengthAwarePaginator
    {
        $table = $query->getModel()->getTable();

        $term = trim((string) $request->string('search'));
        if ($term !== '' && $search !== []) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(function (Builder $q) use ($search, $like, $table) {
                foreach ($search as $column) {
                    if (str_contains($column, '.')) {
                        [$relation, $field] = explode('.', $column);
                        $q->orWhereHas($relation, fn (Builder $r) => $r->where($field, 'like', $like));
                    } else {
                        $q->orWhere("$table.$column", 'like', $like);
                    }
                }
            });
        }

        foreach ($filter as $column) {
            if ($request->filled($column) && is_scalar($request->input($column))) {
                $query->where("$table.$column", $request->input($column));
            }
        }

        if ($dateColumn) {
            $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
            $query->when($request->input('from'), fn (Builder $q, $from) => $q->whereDate("$table.$dateColumn", '>=', $from))
                ->when($request->input('to'), fn (Builder $q, $to) => $q->whereDate("$table.$dateColumn", '<=', $to));
        }

        $requested = (string) $request->string('sort', $default);
        $by = in_array(ltrim($requested, '-'), $sort, true) ? $requested : $default;
        $query->orderBy($table.'.'.ltrim($by, '-'), str_starts_with($by, '-') ? 'desc' : 'asc')->orderBy("$table.id", 'desc');

        return $query->paginate(min(max($request->integer('per_page', 15), 1), 100))->withQueryString();
    }
}
