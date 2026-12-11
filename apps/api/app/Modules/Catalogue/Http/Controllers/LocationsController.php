<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Controllers;

use App\Modules\Catalogue\Actions\CatalogueCache;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Http\Localized;
use App\Modules\Catalogue\Http\Resources\LocationResource;
use App\Modules\Catalogue\Models\Location;
use App\Shared\I18n\Locale;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class LocationsController
{
    /**
     * Places, for the district and town pickers.
     *
     * Without `parent`: the 25 districts. With `parent`: the places inside it (a district's towns).
     * Sorted by name in the request's language.
     *
     * @unauthenticated
     *
     * @throws ModelNotFoundException when the parent place does not exist
     */
    public function __invoke(Request $request, Markets $markets): AnonymousResourceCollection
    {
        $validated = $request->validate([
            // Slug of a district (or other place) whose children to list.
            'parent' => ['sometimes', 'string', 'max:96'],
        ]);
        $parentSlug = $validated['parent'] ?? null;
        $market = $markets->default();
        $locale = Locale::current();

        $places = CatalogueCache::remember("places:{$market->code}:{$locale->value}:".($parentSlug ?? '-'), static function () use ($market, $parentSlug): array {
            $query = Location::query()->where('market_id', $market->id)->where('status', 'active');

            if ($parentSlug === null) {
                $query->where('level', 'district');
            } else {
                $parent = Location::query()->where('market_id', $market->id)->where('slug', $parentSlug)->where('status', 'active')->first()
                    ?? throw (new ModelNotFoundException)->setModel(Location::class, [$parentSlug]);
                $query->where('parent_id', $parent->id);
            }

            return Localized::sortByName($query->get());
        });

        return LocationResource::collection($places);
    }
}
