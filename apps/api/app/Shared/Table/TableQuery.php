<?php

declare(strict_types=1);

namespace App\Shared\Table;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * The state of a back-office list: search, filters, sort and page (10 §14: the data-table kit).
 *
 * The back office reads it from the query string and hands it to the module that owns the data,
 * which applies it to its own query. Only the sorts and filters a screen declares are kept, so a
 * hand-edited URL cannot sort or filter on an arbitrary column.
 *
 *     ?search=nimal&filter[status]=active&sort=name&direction=desc&page=2&per_page=50
 */
final readonly class TableQuery
{
    /** Page sizes a list offers. */
    public const array PER_PAGE = [25, 50, 100];

    /**
     * @param  array<string, string>  $filters  filter key => value
     */
    public function __construct(
        public string $search = '',
        public array $filters = [],
        public ?string $sort = null,
        public string $direction = 'asc',
        public int $page = 1,
        public int $perPage = 25,
    ) {}

    /**
     * @param  list<string>  $sortable  sort keys the screen allows
     * @param  list<string>  $filterable  filter keys the screen allows
     */
    public static function fromRequest(Request $request, array $sortable = [], array $filterable = [], ?string $defaultSort = null, string $defaultDirection = 'asc'): self
    {
        $sort = $request->query('sort');
        $sort = is_string($sort) && in_array($sort, $sortable, true) ? $sort : $defaultSort;

        $direction = $request->query('direction');
        $direction = in_array($direction, ['asc', 'desc'], true) ? $direction : $defaultDirection;
        if ($sort !== $defaultSort && $request->query('direction') === null) {
            $direction = 'asc';
        }

        $filters = [];
        $given = $request->query('filter');
        if (is_array($given)) {
            foreach ($filterable as $key) {
                $value = $given[$key] ?? null;
                if (is_scalar($value) && trim((string) $value) !== '') {
                    $filters[$key] = mb_substr(trim((string) $value), 0, 100);
                }
            }
        }

        $search = $request->query('search');
        $perPage = (int) $request->query('per_page', (string) self::PER_PAGE[0]);

        return new self(
            search: is_string($search) ? mb_substr(trim($search), 0, 100) : '',
            filters: $filters,
            sort: $sort,
            direction: $direction,
            page: max(1, (int) $request->query('page', '1')),
            perPage: in_array($perPage, self::PER_PAGE, true) ? $perPage : self::PER_PAGE[0],
        );
    }

    public function filter(string $key): ?string
    {
        return $this->filters[$key] ?? null;
    }

    /**
     * Narrows the query to rows where any of the columns contains the search text.
     * LIKE wildcards in the text are matched literally.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    public function applySearch(Builder $query, array $columns): Builder
    {
        if ($this->search === '' || $columns === []) {
            return $query;
        }

        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $this->search).'%';
        $grammar = $query->getQuery()->getGrammar();

        return $query->where(static function (Builder $where) use ($columns, $pattern, $grammar): void {
            foreach ($columns as $column) {
                $where->orWhereRaw($grammar->wrap($column)." LIKE ? ESCAPE '!'", [$pattern]);
            }
        });
    }

    /**
     * Orders the query by the chosen sort, then by the tie-breaker so pages never overlap.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, string>  $columns  sort key => column
     * @return Builder<TModel>
     */
    public function applySort(Builder $query, array $columns, string $tieBreaker = 'id'): Builder
    {
        if ($this->sort !== null && isset($columns[$this->sort])) {
            $query->orderBy($columns[$this->sort], $this->direction);
        }

        return $query->orderBy($tieBreaker, $this->sort === null ? $this->direction : 'asc');
    }

    /**
     * Runs the query for the requested page. A page past the end shows the last page.
     *
     * @template TModel of Model
     * @template TRow
     *
     * @param  Builder<TModel>  $query
     * @param  callable(TModel): TRow  $map
     * @return TableResult<TRow>
     */
    public function paginate(Builder $query, callable $map): TableResult
    {
        $total = (clone $query)->toBase()->getCountForPagination();
        $lastPage = max(1, (int) ceil($total / $this->perPage));
        $page = min($this->page, $lastPage);

        $rows = [];
        foreach ($query->forPage($page, $this->perPage)->get() as $model) {
            $rows[] = $map($model);
        }

        return new TableResult($rows, $total, $page, $this->perPage);
    }

    /**
     * The requested page of rows already in memory (short lists, such as the category tree).
     * A page past the end shows the last page.
     *
     * @template TRow
     *
     * @param  list<TRow>  $rows
     * @return TableResult<TRow>
     */
    public function paginateList(array $rows): TableResult
    {
        $total = count($rows);
        $page = min($this->page, max(1, (int) ceil($total / $this->perPage)));

        return new TableResult(array_slice($rows, ($page - 1) * $this->perPage, $this->perPage), $total, $page, $this->perPage);
    }

    /** Whether the row's text contains the search (case-insensitive), for lists in memory. */
    public function matches(string ...$texts): bool
    {
        if ($this->search === '') {
            return true;
        }
        foreach ($texts as $text) {
            if (mb_stripos($text, $this->search) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * For the page props, so the table shows the state it was given.
     *
     * @return array{search: string, filters: array<string, string>, sort: string|null, direction: string, per_page: int}
     */
    public function toArray(): array
    {
        return [
            'search' => $this->search,
            'filters' => $this->filters,
            'sort' => $this->sort,
            'direction' => $this->direction,
            'per_page' => $this->perPage,
        ];
    }
}
