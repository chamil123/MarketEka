<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Resources;

use App\Modules\Listings\Contracts\AdCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A saved ad as the member's list shows it (K-4-11): its card, and what the ad is now.
 *
 * @mixin AdCard
 */
final class SavedAdResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AdCard $card */
        $card = $this->resource;

        return [
            'ad' => new AdCardResource($card),
            // It is on the site: a buyer can still have it.
            'available' => (bool) $card->available,
            // Its page can still be opened (live, or sold or ended in the last 30 days).
            'shown' => (bool) $card->shown,
        ];
    }
}
