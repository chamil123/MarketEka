<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * Editing places for the back office (K-1-19, ADM-01; `locations.manage`).
 *
 * A place's slug, level and parent never change: ads and links refer to them. Names, aliases,
 * postcode, coordinates and status can. Nothing is deleted; a place is retired. Every change is in
 * the audit log and clears the cached place lists.
 *
 * @phpstan-type PlaceRowData array{id: int, slug: string, level: string, name_en: string, name_si: string, name_ta: string, parent: string|null, aliases: list<string>, postcode: string|null, status: string, children: int}
 * @phpstan-type PlaceData array{id: int, slug: string, level: string, parent: array{id: int, name: string}|null, name_en: string, name_si: string, name_ta: string, aliases: list<string>, postcode: string|null, lat: string|null, lng: string|null, status: string, child_level: string|null, children: int, live_listing_count: int}
 */
interface PlaceEditor
{
    /**
     * Searches names in all three languages, slug and aliases. Filters: `level`, `district`
     * (a district's slug: the district and the places in it), `status`. Sorts: `name`, `slug`.
     *
     * @return TableResult<PlaceRowData>
     */
    public function table(TableQuery $query): TableResult;

    /**
     * Districts, for the list's filter.
     *
     * @return list<array{slug: string, name: string}>
     */
    public function districts(): array;

    /** @return PlaceData|null */
    public function find(int $id): ?array;

    /**
     * Adds a place one level below its parent (a town in a district, an area in a town). It starts
     * active.
     *
     * @param  array<string, mixed>  $input  slug, name_en, name_si, name_ta, aliases, postcode, lat, lng
     *
     * @throws ValidationException
     */
    public function create(int $parentId, array $input, int $staffId): int;

    /**
     * @param  array<string, mixed>  $input  name_en, name_si, name_ta, aliases, postcode, lat, lng, status
     *
     * @throws ValidationException
     */
    public function update(int $id, array $input, int $staffId): void;
}
