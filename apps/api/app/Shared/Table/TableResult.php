<?php

declare(strict_types=1);

namespace App\Shared\Table;

/**
 * One page of a back-office list.
 *
 * @template TRow
 */
final readonly class TableResult
{
    /**
     * @param  list<TRow>  $rows
     */
    public function __construct(
        public array $rows,
        public int $total,
        public int $page,
        public int $perPage,
    ) {}

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->total / $this->perPage));
    }

    /**
     * @template TOut
     *
     * @param  callable(TRow): TOut  $map
     * @return TableResult<TOut>
     */
    public function map(callable $map): self
    {
        return new self(array_map($map, $this->rows), $this->total, $this->page, $this->perPage);
    }

    /**
     * @return array{rows: list<TRow>, total: int, page: int, per_page: int, last_page: int}
     */
    public function toArray(): array
    {
        return [
            'rows' => $this->rows,
            'total' => $this->total,
            'page' => $this->page,
            'per_page' => $this->perPage,
            'last_page' => $this->lastPage(),
        ];
    }
}
