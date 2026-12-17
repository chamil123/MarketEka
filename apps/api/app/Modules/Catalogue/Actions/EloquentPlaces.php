<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Actions;

use App\Modules\Catalogue\Contracts\LocationLevel;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\Place;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Catalogue\Models\Location;
use App\Shared\I18n\Text;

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

    public function townsWithin(int $townId, int $km): array
    {
        $town = Location::query()->whereKey($townId)->where('level', LocationLevel::City->value)->first();
        if ($town === null || $town->lat === null || $town->lng === null || $km < 1) {
            return [$townId];
        }
        $lat = (float) $town->lat;
        $lng = (float) $town->lng;
        // A box first (one degree of latitude is about 111 km), then the true distance on the globe.
        $dLat = $km / 111.0;
        $dLng = $km / (111.0 * max(0.1, cos(deg2rad($lat))));
        $near = Location::query()
            ->where('market_id', $town->market_id)
            ->where('level', LocationLevel::City->value)
            ->where('status', 'active')
            ->whereKeyNot($town->id)
            ->whereBetween('lat', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('lng', [$lng - $dLng, $lng + $dLng])
            ->get(['id', 'lat', 'lng']);

        $distances = [];
        foreach ($near as $other) {
            $a = sin(deg2rad((float) $other->lat - $lat) / 2) ** 2
                + cos(deg2rad($lat)) * cos(deg2rad((float) $other->lat)) * sin(deg2rad((float) $other->lng - $lng) / 2) ** 2;
            $distance = 2 * 6371.0 * asin(min(1.0, sqrt($a)));
            if ($distance <= $km) {
                $distances[$other->id] = $distance;
            }
        }
        asort($distances);

        return [$townId, ...array_keys($distances)];
    }

    public function named(LocationLevel $level, string $name, ?int $parentId = null): ?Place
    {
        $wanted = self::fold($name);
        if ($wanted === '' || ! in_array($level, [LocationLevel::District, LocationLevel::City], true) || ($level === LocationLevel::City && $parentId === null)) {
            return null;
        }
        $places = Location::query()
            ->where('market_id', $this->markets->default()->id)
            ->where('level', $level->value)
            ->where('status', 'active')
            ->when($level === LocationLevel::City, static fn ($query) => $query->where('parent_id', $parentId))
            ->orderBy('id')
            ->get();
        // A name of its own first, then another name people use.
        foreach ($places as $place) {
            if (in_array($wanted, array_map(self::fold(...), [$place->slug, $place->name_en, $place->name_si, $place->name_ta]), true)) {
                return self::toData($place);
            }
        }
        foreach ($places as $place) {
            if (in_array($wanted, array_map(self::fold(...), $place->aliases), true)) {
                return self::toData($place);
            }
        }

        return null;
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

    private static function fold(string $name): string
    {
        return mb_strtolower(Text::normalize($name, singleLine: true));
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
