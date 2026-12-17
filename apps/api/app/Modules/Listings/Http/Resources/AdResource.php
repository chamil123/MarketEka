<?php

declare(strict_types=1);

namespace App\Modules\Listings\Http\Resources;

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Catalogue\Contracts\PostingRules;
use App\Modules\Catalogue\Contracts\SafetyNotices;
use App\Modules\Identity\Contracts\Members;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Listings\Actions\AdMapPoint;
use App\Modules\Listings\Actions\AdVisibility;
use App\Modules\Listings\Actions\PhotoFiles;
use App\Modules\Listings\Actions\ValueLabels;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\Features\Features;
use App\Shared\I18n\Locale;
use App\Shared\Reviews\SellerRatings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An ad as buyers see it (K-2-12, 09 §5.4): the photos, the title and price, the place, the
 * category's facts in the request's language (the key ones first), the seller's own text, the
 * seller, how to reach them, and the category's safety advice. Phone numbers are not here: they
 * are shown one tap at a time, with a bot check and a limit (FR-M2, K-4-03).
 *
 * @mixin Listing
 */
final class AdResource extends JsonResource
{
    /** The script of the seller's text, as a language for the page's `lang` attribute. */
    private const array LANG = ['sinh' => 'si', 'taml' => 'ta', 'latn' => 'en'];

    /**
     * The top category and the ad's own (the catalogue has two levels), each with its slug.
     *
     * @return list<array{slug: string, name: string}>
     */
    private static function trail(?PostingRules $category, Locale $locale): array
    {
        if ($category === null) {
            return [];
        }
        $top = $category->topCategoryId === $category->categoryId ? null : app(Categories::class)->postingById($category->topCategoryId);

        return array_map(
            static fn (PostingRules $c): array => ['slug' => (string) $c->slug, 'name' => $c->name($locale)],
            array_values(array_filter([$top, $category])),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Listing $listing */
        $listing = $this->resource;
        $locale = Locale::current();
        $category = app(Categories::class)->postingById($listing->category_id);
        $form = app(AttributeRules::class)->formOf($listing->category_id);
        $places = app(Places::class);
        $city = $listing->city_id === null ? null : $places->find($listing->city_id);
        $district = $listing->district_id === null ? null : $places->find($listing->district_id);
        $seller = app(Members::class)->find($listing->user_id);
        $trust = app(TrustFacts::class)->of([$listing->user_id])[$listing->user_id] ?? null;
        $files = app(PhotoFiles::class);
        $facts = app(ValueLabels::class)->of($listing->category_id, $listing->attribute_values, $locale);

        return [
            'id' => (string) $listing->public_id,
            // The address part: /{lang}/ad/{slug}-{id}.
            'slug' => (string) $listing->slug,
            'status' => $listing->status,
            // false: sold or ended; the page stays for 30 days with "no longer available" and is not indexed.
            'available' => AdVisibility::of($listing) === AdVisibility::Public,
            'title' => (string) $listing->title,
            'description' => (string) $listing->description,
            // The language the seller wrote in (en, si, ta), for the text's `lang` attribute; null when mixed.
            'text_lang' => self::LANG[$listing->text_script ?? ''] ?? null,
            'ad_type' => $listing->ad_type,
            'category' => [
                'slug' => (string) ($category->slug ?? ''),
                /** @var list<string> Names from the top category down: ["Vehicles", "Cars"]. */
                'path' => array_map('strval', $category?->pathIn($locale) ?? []),
                /** @var list<array{slug: string, name: string}> The top category, then the ad's own, with their slugs: the breadcrumb (K-3-15). */
                'trail' => self::trail($category, $locale),
            ],
            // The item's condition as the catalogue stores it (new, used, reconditioned, refurbished); null when the category does not ask.
            'condition' => $listing->condition === null ? null : (string) $listing->condition,
            /** @var array{amount_minor: int, currency: string, period: string|null}|null The price; `period`: what it is for on a rent or a hire (month, day, year, night, week, hour, km), null for a sale (K-2-10). */
            'price' => $listing->price_minor === null ? null : ['amount_minor' => (int) $listing->price_minor, 'currency' => (string) $listing->currency, 'period' => $listing->price_period === null ? null : (string) $listing->price_period],
            'negotiable' => (bool) $listing->is_negotiable,
            // A paid "Urgent" label runs on the ad now (K-6-06): shown as paid for (BR8).
            'urgent' => $listing->urgent_until !== null && $listing->urgent_until->isFuture(),
            // Its seller marked the item reserved for a buyer (K-5-07): it stays on the site; a buyer may still ask.
            'reserved' => $listing->status === ListingStatus::Live && $listing->reserved_at !== null,
            /** @var array{city: string, district: string}|null */
            'place' => $city === null || $district === null ? null : ['city' => $city->name($locale), 'district' => $district->name($locale)],
            /** @var array{lat: float, lng: float, radius_m: int}|null Where the ad is on a map, when the seller put a pin on one (D28: property and land): the area, never the exact place. The point is moved to the nearest point of a grid (about 550 m apart); `radius_m` is the circle to draw around it, which covers the place. Null: no pin. */
            'map' => AdMapPoint::of($form, (array) $listing->attribute_values),
            /** @var list<array{field: string, label: string, key: bool}> Every public field, in the form's order; `key`: one of the few shown first ("Key facts"). */
            'facts' => array_values(array_map(static fn (array $fact): array => [
                'field' => (string) $fact['field'],
                'label' => (string) $fact['label'],
                'key' => (bool) ($form?->field($fact['key'])->onCard ?? false),
            ], array_filter($facts, static fn (array $fact): bool => $fact['label'] !== ''))),
            /** @var list<array{full: string|null, screen: string|null, medium: string|null, thumb: string|null, width: int|null, height: int|null, screen_width: int|null, medium_width: int|null, thumb_width: int|null}> The cover first. Four sizes (K-3-19): `full` (up to 2048 px, `width` × `height`), `screen` (up to 1280 px), `medium` (up to 800 px, for most phones) and `thumb` (up to 480 px), each with its width, for `srcset`. `screen` and `medium` are null for a photo processed before they existed. */
            'photos' => $listing->media->map(static fn (ListingMedia $media): array => [
                'full' => $files->publicLink($media, 'full'),
                'screen' => $files->publicLink($media, 'screen'),
                'medium' => $files->publicLink($media, 'medium'),
                'thumb' => $files->publicLink($media, 'thumb'),
                'width' => $media->width,
                'height' => $media->height,
                'screen_width' => $files->widthOf($media, 'screen'),
                'medium_width' => $files->widthOf($media, 'medium'),
                'thumb_width' => $files->widthOf($media, 'thumb'),
            ])->values()->all(),
            'seller' => [
                'id' => (string) ($seller->publicId ?? ''),
                // The name the seller chose to show; null: none given.
                'name' => $seller?->displayName,
                // private or trader.
                'kind' => (string) $listing->seller_kind,
                // The name of the seller's business, verified by staff from its papers: the "Verified business" badge (K-5-01); or of the verified business whose team they work for (K-5-02). Null: neither.
                'verified_business' => $trust?->verifiedBusiness,
                // That business's shop page (/shop/{id}, K-5-03): its owner's public id, the seller's own or that of the business whose team they work for (K-5-02). Null: none.
                'shop' => $trust?->shop,
                'member_since' => $seller?->memberSince?->toIso8601ZuluString(),
                'phone_verified' => (bool) $seller?->hasVerifiedPhone(),
                // Staff checked the seller's identity paper (K-5-10): "ID checked". It says what was checked, not that the seller is safe. False while the check is not offered.
                'id_checked' => (bool) $trust?->identityChecked,
                'live_ads' => Listing::query()->where('user_id', $listing->user_id)->where('status', ListingStatus::Live->value)->count(),
                /** @var array{speed: 'hour'|'hours'|'day'|'days', rate: int}|null How the seller answers buyers (K-4-09): usually within an hour, a few hours, a day, or more; and the share of chats they answer, in per cent. Null until there is enough to say. */
                'response' => $trust?->replies?->shown(),
                /** @var array{count: int, average: float|null}|null The seller's published reviews (K-5-09): how many, and the average to one decimal once there are enough. Null while reviews are off. */
                'rating' => app(Features::class)->enabled('reviews') ? app(SellerRatings::class)->of($listing->user_id)->toArray() : null,
            ],
            // How buyers reach the seller, only what the seller offers: chat always (FR-M1); a call and WhatsApp when they chose numbers.
            'contact' => [
                'chat' => (bool) $listing->allow_chat,
                'phone' => $listing->contact_phone_ids !== [],
                'whatsapp' => (bool) $listing->allow_whatsapp,
            ],
            /** @var array{key: string, title: string, short: string, checklist: list<string>}|null The category's safety advice; its page in the safety centre is /safety/{key} (K-4-10). */
            'safety' => app(SafetyNotices::class)->forCategory($listing->category_id, $locale),
            'published_at' => $listing->published_at?->toIso8601ZuluString(),
            'expires_at' => $listing->expires_at?->toIso8601ZuluString(),
            'sold_at' => $listing->sold_at?->toIso8601ZuluString(),
        ];
    }
}
