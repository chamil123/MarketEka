<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * Editing the help pages and the about page for the back office (K-4-21, ADM-05; `content.manage`).
 *
 * A page has a title, a one-line summary and a body in each of the three languages, all required.
 * Its key is its address (`/{lang}/help/{key}`) and never changes. Staff add help pages; the about
 * page comes from the policy pack and cannot be retired. Nothing is deleted: a page is retired.
 * Every change is audited (`catalogue.page.*`) and clears the catalogue cache, so the website
 * shows it within the hour (its cache).
 *
 * @phpstan-type PageData array{id: int, key: string, group: string, title_en: string, title_si: string, title_ta: string, summary_en: string, summary_si: string, summary_ta: string, body_en: string, body_si: string, body_ta: string, position: int, status: string, updated_at: string|null}
 */
interface PageEditor
{
    /**
     * Searches the key and the titles. Filters: `group`, `status`. Sorts: `position`, `updated`.
     *
     * @return TableResult<PageData>
     */
    public function table(TableQuery $query): TableResult;

    /** @return PageData|null */
    public function find(int $id): ?array;

    /**
     * A new help page.
     *
     * @param  array<string, mixed>  $input  key, position, title_*, summary_*, body_*
     *
     * @throws ValidationException
     */
    public function create(array $input, int $staffId): int;

    /**
     * @param  array<string, mixed>  $input  position, title_*, summary_*, body_*, status (active or retired)
     *
     * @throws ValidationException
     */
    public function update(int $id, array $input, int $staffId): void;
}
