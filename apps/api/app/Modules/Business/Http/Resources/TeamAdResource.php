<?php

declare(strict_types=1);

namespace App\Modules\Business\Http\Resources;

use App\Modules\Listings\Contracts\TeamAd;
use App\Modules\Listings\Contracts\TeamAdMove;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the business's ads in its team's list (K-5-05; 09 §5.10 "Ads"): what it is, where it
 * stands, whose it is, and what the team's tools can do with it now.
 */
final class TeamAdResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{ad: TeamAd, seller: array{id: string, name: string|null, you: bool}|null} $row */
        $row = $this->resource;
        $ad = $row['ad'];

        return [
            'id' => $ad->publicId,
            // The public page's address part, /{lang}/ad/{slug}-{id}.
            'slug' => $ad->slug,
            'title' => $ad->title,
            /** @var string|null The language of the title's script, for the page's `lang` attribute; null when unknown. */
            'text_lang' => $ad->textLang,
            /** @var 'pending_review'|'live'|'returned'|'paused'|'sold'|'expired'|'removed' In review, live, returned to fix, paused, sold, ended or removed. */
            'status' => $ad->status->value,
            /** @var bool Off the site because of decisions on the seller's account (K-2-21), whatever its status. */
            'held' => $ad->held,
            /** @var bool Buyers can open its page now: live and not held. */
            'shown' => $ad->shown(),
            /** @var array{slug: string, path: list<string>} Its category; `path` the names from the top category down. */
            'category' => ['slug' => $ad->categorySlug, 'path' => $ad->categoryPath],
            /** @var 'sell'|'rent'|'wanted'|'service'|'job' */
            'ad_type' => $ad->adType->value,
            /** @var array{amount_minor: int, currency: string}|null */
            'price' => $ad->priceMinor === null ? null : ['amount_minor' => $ad->priceMinor, 'currency' => $ad->currency],
            /** @var string|null What a rent is for: night, day, month or year; null for other ads. */
            'price_period' => $ad->pricePeriod,
            /** @var string|null The cover's thumbnail (a link that works for an hour); null without photos. */
            'cover_url' => $ad->coverUrl,
            /** @var array{id: string, name: string|null, you: bool}|null The team member whose ad it is: their id, the name they chose, and whether it is the member's own. */
            'seller' => $row['seller'],
            'expires_at' => $ad->expiresAt?->toIso8601ZuluString(),
            'published_at' => $ad->publishedAt?->toIso8601ZuluString(),
            'updated_at' => $ad->updatedAt?->toIso8601ZuluString(),
            /** @var bool Marked reserved for a buyer (K-5-07): still on the site, labelled so. */
            'reserved' => $ad->reserved,
            /** @var bool Runs again by itself when it ends (K-5-07): traders' live ads only. */
            'auto_renew' => $ad->autoRenew,
            /** @var array{pause: bool, resume: bool, sold: bool, renew: bool, price: bool, reserved: bool, auto_renew: bool} What the team's tools can do with it now: the moves (POST /me/business/ads/moves), a new price (POST /me/business/ads/prices: live or paused ads), and switching `reserved` or `auto_renew` (POST /me/business/ads/flags). */
            'actions' => [
                'pause' => in_array(TeamAdMove::Pause, $ad->moves, true),
                'resume' => in_array(TeamAdMove::Resume, $ad->moves, true),
                'sold' => in_array(TeamAdMove::Sold, $ad->moves, true),
                'renew' => in_array(TeamAdMove::Renew, $ad->moves, true),
                'price' => $ad->priceable,
                'reserved' => $ad->reservable,
                'auto_renew' => $ad->autoRenewable,
            ],
        ];
    }
}
