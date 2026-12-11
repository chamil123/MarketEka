<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Http\Resources;

use App\Modules\Catalogue\Contracts\LocationLevel;
use App\Modules\Catalogue\Http\Localized;
use App\Modules\Catalogue\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A place, for pickers and for location pages.
 *
 * @mixin Location
 */
final class LocationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Location $location */
        $location = $this->resource;

        return [
            // URL segment, e.g. "colombo-5" in /si/ads/colombo-5.
            'slug' => (string) $location->slug,
            /** @var LocationLevel */
            'level' => LocationLevel::from($location->level),
            'name' => Localized::text($location, 'name'),
        ];
    }
}
