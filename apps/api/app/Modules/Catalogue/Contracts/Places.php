<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * Looks up active places of the default market, for modules that store a place by id
 * (a member's district, K-1-13) and for search by place (K-3-07). Pickers use GET /api/v1/locations.
 *
 * Slugs are unique in a market whatever the level (a town named like its district is
 * `kandy-city`), so one slug names one province, district or town.
 */
interface Places
{
    /** An active district, by its slug ("colombo"). */
    public function district(string $slug): ?Place;

    /** An active town of a district, by its slug ("nugegoda" in Colombo). */
    public function cityIn(int $districtId, string $slug): ?Place;

    /** Any place by id, whatever its status: stored references stay readable after a place is retired. */
    public function find(int $id): ?Place;

    /** An active place of any level by its slug ("western-province", "colombo", "nugegoda"). */
    public function bySlug(string $slug): ?Place;

    /**
     * The active places among these ids, by id, in one query (search's counts by place). A retired
     * place, or an id that is not a place, is left out.
     *
     * @param  list<int>  $ids
     * @return array<int, Place>
     */
    public function findActive(array $ids): array;
}
