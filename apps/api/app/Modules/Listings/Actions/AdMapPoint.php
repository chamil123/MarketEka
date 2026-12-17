<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\CategoryForm;

/**
 * Where an ad is on the map for buyers (D28, 11 Dec 2026): the point the seller put on a map field
 * of the category's form (a field of type "location", such as property's and land's `map_pin`),
 * moved to the nearest point of a grid (config/listings.php `map`), so the page shows the area and
 * never the exact place, as the field's help promises the seller. Nothing when the form has no
 * such field, the field is private, or the seller left it empty. Which categories have one is the
 * catalogue's choice, not this code's.
 */
final class AdMapPoint
{
    /**
     * @param  array<string, mixed>  $values  the ad's field values, as stored
     * @return array{lat: float, lng: float, radius_m: int}|null
     */
    public static function of(?CategoryForm $form, array $values): ?array
    {
        foreach ($form->fields ?? [] as $field) {
            if ($field->type !== AttributeType::Location || $field->private) {
                continue;
            }
            $point = $values[$field->key] ?? null;
            if (! is_array($point) || ! is_numeric($point['lat'] ?? null) || ! is_numeric($point['lng'] ?? null)) {
                continue;
            }
            $grid = max(0.0001, (float) config('listings.map.grid', 0.005));

            return [
                'lat' => self::snap((float) $point['lat'], $grid),
                'lng' => self::snap((float) $point['lng'], $grid),
                'radius_m' => (int) config('listings.map.radius_m', 500),
            ];
        }

        return null;
    }

    private static function snap(float $degrees, float $grid): float
    {
        return round(round($degrees / $grid) * $grid, 6);
    }
}
