<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Resources;

use App\Modules\Listings\Contracts\AdCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A saved ad as the member's list shows it (K-4-11): its card, what the ad is now, and what it
 * cost when it was saved if it is cheaper today (K-5-16).
 */
final class SavedAdResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{card: AdCard, was: int|null} $saved */
        $saved = $this->resource;
        $card = $saved['card'];
        $was = $saved['was'];

        return [
            'ad' => new AdCardResource($card),
            // It is on the site: a buyer can still have it.
            'available' => (bool) $card->available,
            // Its page can still be opened (live, or sold or ended in the last 30 days).
            'shown' => (bool) $card->shown,
            /** @var int|null The price when the member saved it, in minor units, while the ad is on the site for less; else null. */
            'price_was_minor' => $card->available && $was !== null && $card->priceMinor !== null && $card->priceMinor < $was ? (int) $was : null,
        ];
    }
}
