<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * Editing the search synonym dictionary for the back office (K-3-04, ADM-10; `catalogue.manage`).
 *
 * A group is a term and its equivalents (one to 30, each up to 96 characters), with a scope.
 * The term names the group and is unique; it can change. Nothing is deleted: a group is retired.
 * Every change is audited (`catalogue.synonym.*`), clears the catalogue cache and sends
 * SynonymsChanged, so search uses it within a minute.
 *
 * @phpstan-type SynonymData array{id: int, term: string, equivalents: list<string>, scope: string, status: string, updated_at: string|null}
 */
interface SynonymEditor
{
    /**
     * Searches the term and the equivalents. Filters: `scope`, `status`. Sorts: `term`, `updated`.
     *
     * @return TableResult<SynonymData>
     */
    public function table(TableQuery $query): TableResult;

    /** @return SynonymData|null */
    public function find(int $id): ?array;

    /**
     * @param  array<string, mixed>  $input  term, equivalents (list), scope
     *
     * @throws ValidationException
     */
    public function create(array $input, int $staffId): int;

    /**
     * @param  array<string, mixed>  $input  term, equivalents (list), scope, status (active or retired)
     *
     * @throws ValidationException
     */
    public function update(int $id, array $input, int $staffId): void;
}
