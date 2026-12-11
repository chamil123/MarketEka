<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Resources;

use App\Modules\Search\Actions\ViewedAd;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An ad in a recently viewed list (K-4-15): its card, whether a buyer can still have it, and when
 * the member last opened it (null for a guest's list, whose times stay on their device).
 *
 * @mixin ViewedAd
 */
final class ViewedAdResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ViewedAd $viewed */
        $viewed = $this->resource;

        return [
            'ad' => new AdCardResource($viewed->card),
            // It is on the site; false: sold or ended lately, its page still open.
            'available' => (bool) $viewed->card->available,
            'viewed_at' => $viewed->viewedAt?->toIso8601ZuluString(),
        ];
    }
}
