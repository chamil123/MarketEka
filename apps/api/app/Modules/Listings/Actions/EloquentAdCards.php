<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\Place;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\TrustFacts;
use App\Modules\Listings\Contracts\AdCard;
use App\Modules\Listings\Contracts\AdCards;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\I18n\Locale;
use Illuminate\Database\Eloquent\Collection;

/**
 * Cards in a few queries whatever their number: the ads, their covers, their places, their
 * sellers' trust facts; each category's form is read once for the whole list. The key
 * facts are the category's `show_on_card` fields worded by ValueLabels, as on the ad page; a
 * yes/no fact is its field's name when yes ("Registered owner") and left out when no.
 */
final class EloquentAdCards implements AdCards
{
    private const int FACTS = 3;

    private const array LANG = ['sinh' => 'si', 'taml' => 'ta', 'latn' => 'en'];

    private const array COLUMNS = ['id', 'public_id', 'user_id', 'slug', 'title', 'text_script', 'category_id', 'ad_type', 'price_minor', 'price_period', 'currency', 'city_id', 'district_id', 'attribute_values', 'cover_media_id', 'media_count', 'seller_kind', 'published_at', 'urgent_until', 'reserved_at'];

    public function __construct(
        private readonly AttributeRules $forms,
        private readonly Places $places,
        private readonly ValueLabels $labels,
        private readonly PhotoFiles $files,
        private readonly TrustFacts $trust,
    ) {}

    public function of(array $publicIds, Locale $locale): array
    {
        if ($publicIds === []) {
            return [];
        }
        $ads = Listing::query()
            ->where('status', ListingStatus::Live->value)->whereNull('held_at')->whereIn('public_id', array_values(array_unique($publicIds)))
            ->get(self::COLUMNS);

        $cards = [];
        foreach ($this->cards($ads, $locale) as $card) {
            $cards[$card->publicId] = $card;
        }

        return $cards;
    }

    public function ofListings(array $listingIds, Locale $locale): array
    {
        if ($listingIds === []) {
            return [];
        }
        $ads = Listing::query()->whereIn('id', array_values(array_unique($listingIds)))
            ->get([...self::COLUMNS, 'status', 'held_at', 'sold_at', 'expires_at', 'updated_at']);

        $cards = [];
        foreach ($this->cards($ads, $locale, byVisibility: true) as $id => $card) {
            $cards[$id] = $card;
        }

        return $cards;
    }

    public function ofAds(array $publicIds, Locale $locale): array
    {
        if ($publicIds === []) {
            return [];
        }
        $ads = Listing::query()->whereIn('public_id', array_values(array_unique($publicIds)))
            ->get([...self::COLUMNS, 'status', 'held_at', 'sold_at', 'expires_at', 'updated_at']);

        $cards = [];
        foreach ($this->cards($ads, $locale, byVisibility: true) as $card) {
            $cards[$card->publicId] = $card;
        }

        return $cards;
    }

    public function ofSeller(int $sellerId, int $page, int $perPage, Locale $locale): array
    {
        return $this->ofSellers([$sellerId], $page, $perPage, $locale);
    }

    public function ofSellers(array $sellerIds, int $page, int $perPage, Locale $locale): array
    {
        $live = Listing::query()->whereIn('user_id', array_values(array_unique($sellerIds)))->where('status', ListingStatus::Live->value)->whereNull('held_at');
        $total = (clone $live)->count();
        $ads = $live->orderByDesc('published_at')->orderByDesc('id')->forPage(max(1, $page), max(1, $perPage))->get(self::COLUMNS);

        return ['cards' => array_values($this->cards($ads, $locale)), 'total' => $total];
    }

    /** Text that staff have not approved, or refused: under review, returned, removed or held. */
    private static function unapproved(Listing $ad): bool
    {
        return $ad->held_at !== null
            || in_array($ad->status, [ListingStatus::PendingReview, ListingStatus::Returned, ListingStatus::Removed, ListingStatus::Draft], true);
    }

    /**
     * @param  Collection<int, Listing>  $ads
     * @return array<int, AdCard> by listing id
     */
    private function cards(Collection $ads, Locale $locale, bool $byVisibility = false): array
    {
        $covers = ListingMedia::query()->whereIn('id', $ads->pluck('cover_media_id')->filter()->all())->where('status', PhotoStatus::Ready->value)->get()->keyBy('id');
        $places = $this->places($ads->pluck('city_id')->merge($ads->pluck('district_id'))->filter()->map(intval(...))->unique()->values()->all());
        $sellers = $this->trust->of($ads->pluck('user_id')->map(intval(...))->unique()->values()->all());

        /** @var array<int, CategoryForm|null> $forms */
        $forms = [];
        $cards = [];
        foreach ($ads as $ad) {
            if (! array_key_exists($ad->category_id, $forms)) {
                $forms[$ad->category_id] = $this->forms->formOf($ad->category_id);
            }
            $visibility = $byVisibility ? AdVisibility::of($ad) : AdVisibility::Public;
            $cover = $ad->cover_media_id === null || ! $visibility->shown() ? null : $covers->get($ad->cover_media_id);
            // Saved ads and chats show an ad that left the site too. Its words are left out while
            // they are not approved: an edit waiting for review, an ad returned or removed by
            // staff, or held. A seller could otherwise put unreviewed text in front of every
            // member who saved the ad (security review, 9 Dec 2026). Only the id and state remain.
            $withheld = $byVisibility && self::unapproved($ad);
            $cards[$ad->id] = new AdCard(
                publicId: $ad->public_id,
                slug: $ad->slug,
                title: $withheld ? '' : $ad->title,
                textLang: $withheld ? null : self::LANG[$ad->text_script ?? ''] ?? null,
                adType: $ad->ad_type,
                priceMinor: $withheld ? null : $ad->price_minor,
                currency: $ad->currency,
                city: $withheld || $ad->city_id === null ? null : $places[(int) $ad->city_id]?->name($locale),
                district: $withheld || $ad->district_id === null ? null : $places[(int) $ad->district_id]?->name($locale),
                facts: $withheld ? [] : $this->facts($ad, $forms[$ad->category_id], $locale),
                photo: $cover instanceof ListingMedia ? $this->files->publicLink($cover, 'thumb') : null,
                photoCount: $ad->media_count,
                sellerKind: $ad->seller_kind,
                publishedAt: $ad->published_at,
                shown: $visibility->shown(),
                available: $visibility === AdVisibility::Public,
                sellerPhoneVerified: $sellers[$ad->user_id]->phoneVerified ?? false,
                categoryId: $ad->category_id,
                pricePeriod: $ad->price_period,
                sellerVerifiedBusiness: ($sellers[$ad->user_id]->verifiedBusiness ?? null) !== null,
                urgent: $ad->urgent_until !== null && $ad->urgent_until->isFuture(),
                reserved: ! $withheld && $ad->reserved_at !== null,
            );
        }

        return $cards;
    }

    /** @return list<string> */
    private function facts(Listing $ad, ?CategoryForm $form, Locale $locale): array
    {
        $facts = [];
        foreach ($this->labels->withForm($form, $ad->attribute_values, $locale) as $fact) {
            $field = $form?->field($fact['key']);
            if ($field === null || ! $field->onCard || $field->private) {
                continue;
            }
            $label = is_bool($fact['value']) ? ($fact['value'] ? $fact['field'] : '') : $fact['label'];
            if ($label !== '') {
                $facts[] = $label;
            }
            if (count($facts) === self::FACTS) {
                break;
            }
        }

        return $facts;
    }

    /**
     * The places of these ids, active or not (an ad keeps its town's name after the town is retired).
     *
     * @param  list<int>  $ids
     * @return array<int, Place|null>
     */
    private function places(array $ids): array
    {
        $found = $this->places->findActive($ids);
        foreach ($ids as $id) {
            $found[$id] ??= $this->places->find($id);
        }

        return $found;
    }
}
