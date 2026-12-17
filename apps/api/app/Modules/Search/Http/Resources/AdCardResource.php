<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Resources;

use App\Modules\Listings\Contracts\AdCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An ad as a results page shows it (K-3-10, 09 §5.3), in the request's language.
 *
 * @mixin AdCard
 */
final class AdCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AdCard $card */
        $card = $this->resource;

        return [
            'id' => (string) $card->publicId,
            // The address part: /{lang}/ad/{slug}-{id}.
            'slug' => (string) $card->slug,
            'title' => (string) $card->title,
            // The language the seller wrote the title in (en, si, ta), for its `lang` attribute; null when mixed.
            'text_lang' => $card->textLang,
            'ad_type' => $card->adType,
            /** @var array{amount_minor: int, currency: string, period: string|null}|null The price; `period`: what it is for on a rent or a hire (month, day, year, night, week, hour, km), null for a sale. */
            'price' => $card->priceMinor === null ? null : ['amount_minor' => (int) $card->priceMinor, 'currency' => (string) $card->currency, 'period' => $card->pricePeriod],
            /** @var array{city: string, district: string}|null */
            'place' => $card->city === null || $card->district === null ? null : ['city' => (string) $card->city, 'district' => (string) $card->district],
            /** @var list<string> Up to three key facts from the category, worded in the request's language: "2017", "85,000 km", "Hybrid". */
            'facts' => array_map('strval', $card->facts),
            // A link to the cover's thumbnail, to use as given; null when the ad has no photos.
            'photo' => $card->photo,
            'photo_count' => (int) $card->photoCount,
            // private or trader.
            'seller_kind' => (string) $card->sellerKind,
            // The seller proved a phone number: a fact badge (K-4-09, 09 §5.3).
            'seller_phone_verified' => (bool) $card->sellerPhoneVerified,
            // Staff verified the seller's business from its papers: the "Verified business" badge (K-5-01).
            'seller_verified_business' => (bool) $card->sellerVerifiedBusiness,
            // A paid "Urgent" label runs on the ad now (K-6-06): always shown as paid for (BR8).
            'urgent' => (bool) $card->urgent,
            // Its seller marked the item reserved for a buyer (K-5-07): still on the site.
            'reserved' => (bool) $card->reserved,
            'published_at' => $card->publishedAt?->toIso8601ZuluString(),
        ];
    }
}
