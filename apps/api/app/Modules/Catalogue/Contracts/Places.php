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

    /**
     * An active district, or an active town of a district, by what people write in a file
     * (K-5-06): its slug, its name in any of the three languages or one of its other names,
     * whatever the case. A town needs its district's id.
     */
    public function named(LocationLevel $level, string $name, ?int $parentId = null): ?Place;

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

    /**
     * The ids of the active towns within this many kilometres of a town, itself first, then the
     * nearest first (radius search, K-5-14). Straight-line distance between the towns' centres, as
     * the places data gives them. A place that is not a town, or has no position, gives only itself.
     *
     * @return list<int>
     */
    public function townsWithin(int $townId, int $km): array;
}
