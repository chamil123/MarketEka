<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Contracts\LocationLevel;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\Place;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Catalogue\Models\Location;

final class EloquentPlaces implements Places
{
    public function __construct(private readonly Markets $markets) {}

    public function district(string $slug): ?Place
    {
        $place = Location::query()
            ->where('market_id', $this->markets->default()->id)
            ->where('level', LocationLevel::District->value)
            ->where('slug', $slug)
            ->where('status', 'active')
            ->first();

        return $place === null ? null : self::toData($place);
    }

    public function cityIn(int $districtId, string $slug): ?Place
    {
        $place = Location::query()
            ->where('parent_id', $districtId)
            ->where('level', LocationLevel::City->value)
            ->where('slug', $slug)
            ->where('status', 'active')
            ->first();

        return $place === null ? null : self::toData($place);
    }

    public function find(int $id): ?Place
    {
        $place = Location::query()->find($id);

        return $place === null ? null : self::toData($place);
    }

    public function bySlug(string $slug): ?Place
    {
        $place = Location::query()
            ->where('market_id', $this->markets->default()->id)
            ->where('slug', $slug)
            ->where('status', 'active')
            ->first();

        return $place === null ? null : self::toData($place);
    }

    public function findActive(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $places = [];
        foreach (Location::query()->whereIn('id', array_values(array_unique($ids)))->where('status', 'active')->get() as $place) {
            $places[(int) $place->id] = self::toData($place);
        }

        return $places;
    }

    private static function toData(Location $place): Place
    {
        return new Place(
            id: $place->id,
            slug: $place->slug,
            level: LocationLevel::from($place->level),
            names: ['en' => $place->name_en, 'si' => $place->name_si, 'ta' => $place->name_ta],
            parentId: $place->parent_id === null ? null : (int) $place->parent_id,
            lat: $place->lat === null ? null : (float) $place->lat,
            lng: $place->lng === null ? null : (float) $place->lng,
            aliases: $place->aliases,
        );
    }
}
