<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Controllers;

use App\Modules\Listings\Actions\AdVisibility;
use App\Modules\Listings\Http\Resources\AdResource;
use App\Modules\Listings\Models\Listing;
use App\Shared\Http\ApiException;
use Illuminate\Http\JsonResponse;

final class AdController
{
    /**
     * An ad as buyers see it (K-2-12). Live ads, and ads sold or ended in the last 30 days
     * (`available: false`, 12 §3.6). An ad sold or ended longer ago, or removed for breaking the
     * rules, is gone (410). One not on the site (in review, returned, paused) does not exist (404).
     *
     * @unauthenticated
     *
     * @throws ApiException ad_gone (410), not_found (404)
     */
    public function show(string $id): AdResource
    {
        $listing = Listing::query()->with('media')->where('public_id', $id)->first();
        $visibility = $listing === null ? AdVisibility::Hidden : AdVisibility::of($listing);

        if ($visibility === AdVisibility::Gone) {
            throw new ApiException('ad_gone', 'listings::errors.ad_gone', 410);
        }
        if ($listing === null || ! $visibility->shown()) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return new AdResource($listing);
    }

    /**
     * Whether an ad's page is shown, and how (K-3-17), for the website to answer with the right
     * HTTP status before it draws the page: `public` (live) or `ended` (sold or ended in the last
     * 30 days, shown as no longer available). An ad gone for good is 410; one not on the site,
     * 404. The same rules as the ad itself, in one small query.
     *
     * @unauthenticated
     *
     * @throws ApiException ad_gone (410), not_found (404)
     */
    public function state(string $id): JsonResponse
    {
        $listing = Listing::query()->where('public_id', $id)->first(['id', 'status', 'held_at', 'sold_at', 'expires_at', 'updated_at']);
        $visibility = $listing === null ? AdVisibility::Hidden : AdVisibility::of($listing);

        if ($visibility === AdVisibility::Gone) {
            throw new ApiException('ad_gone', 'listings::errors.ad_gone', 410);
        }
        if (! $visibility->shown()) {
            throw new ApiException('not_found', 'errors.not_found', 404);
        }

        return response()->json([
            'data' => [
                /** @var 'public'|'ended' */
                'state' => $visibility->value,
            ],
        ]);
    }
}
