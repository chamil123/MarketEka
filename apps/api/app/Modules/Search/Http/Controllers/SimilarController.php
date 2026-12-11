<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Controllers;

use App\Modules\Listings\Contracts\AdCard;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Listings\Contracts\SearchableAds;
use App\Modules\Search\Actions\SimilarAds;
use App\Modules\Search\Contracts\SearchUnavailable;
use App\Modules\Search\Http\Resources\AdCardResource;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class SimilarController
{
    public function __construct(
        private readonly SearchableAds $ads,
        private readonly SimilarAds $similar,
        private readonly AdCards $cards,
    ) {}

    /**
     * Ads like this one, for its page.
     *
     * Live ads of the same category and kind of ad, the closest first: the same brand and model
     * nearby, then anywhere, then the same brand, then a similar price, then the rest of the
     * category. At most 6, never the ad itself. Also for an ad that was sold or ended in the last
     * 30 days, and for one gone for good, whose pages point to live ones instead (12 §3.6, K-3-17).
     * An ad that was never on the site is not found.
     *
     * @unauthenticated
     *
     * @throws ApiException not_found (404) for an ad whose page is not shown, search_unavailable (503)
     */
    public function __invoke(string $id): AnonymousResourceCollection
    {
        $ad = $this->ads->shown($id, orGone: true) ?? throw new ApiException('not_found', 'errors.not_found', 404);

        try {
            $ids = $this->similar->of($ad, (int) config('search.similar.limit'));
        } catch (SearchUnavailable $e) {
            report($e);

            throw new ApiException('search_unavailable', 'search::errors.unavailable', 503);
        }
        $cards = $this->cards->of($ids, Locale::current());

        return AdCardResource::collection(array_values(array_filter(array_map(static fn (string $id): ?AdCard => $cards[$id] ?? null, $ids))));
    }
}
