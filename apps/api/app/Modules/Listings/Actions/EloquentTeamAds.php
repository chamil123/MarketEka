<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Listings\Contracts\AdFlag;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\TeamAd;
use App\Modules\Listings\Contracts\TeamAdFilter;
use App\Modules\Listings\Contracts\TeamAdMove;
use App\Modules\Listings\Contracts\TeamAdOutcome;
use App\Modules\Listings\Contracts\TeamAdPage;
use App\Modules\Listings\Contracts\TeamAds;
use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use App\Shared\I18n\Text;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A business's ads for its team's tools (K-5-05; TeamAds). Moves go through the status machine as
 * the seller's own would, naming the team member in the history; a new price is set as when the
 * seller changes it (D17): at once, recorded in the price history, sent to search, and carried
 * into a change the seller has open, so that saving it later does not undo the new price [A].
 */
final readonly class EloquentTeamAds implements TeamAds
{
    /** The script of an ad's text, as a language for the page's `lang` attribute. */
    private const array LANG = ['sinh' => 'si', 'taml' => 'ta', 'latn' => 'en'];

    /** Ads whose price can be changed here: on the site, or paused. A returned ad is fixed in the wizard. */
    private const array PRICEABLE = [ListingStatus::Live, ListingStatus::Paused];

    public function __construct(
        private ListingStateMachine $lifecycle,
        private Categories $categories,
        private AttributeRules $forms,
        private PhotoFiles $photos,
        private AdFlags $flags,
    ) {}

    public function page(array $sellerIds, TeamAdFilter $filter, int $page, int $perPage, Locale $locale): TeamAdPage
    {
        $list = $this->filtered(self::of($sellerIds), $filter, $sellerIds)
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(max(1, $perPage), page: max(1, $page));

        /** @var list<Listing> $ads */
        $ads = $list->items();
        $covers = ListingMedia::query()->whereIn('id', array_values(array_filter(array_map(static fn (Listing $ad): ?int => $ad->cover_media_id, $ads))) ?: [0])->get()->keyBy('id');

        $counts = self::of($sellerIds)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status')->all();
        $byStatus = [];
        foreach (ListingStatus::cases() as $status) {
            if ($status !== ListingStatus::Draft) {
                $byStatus[$status->value] = (int) ($counts[$status->value] ?? 0);
            }
        }

        $categories = [];
        foreach (self::of($sellerIds)->distinct()->pluck('category_id') as $id) {
            $rules = $this->categories->postingById((int) $id);
            if ($rules !== null) {
                $categories[] = ['slug' => $rules->slug, 'name' => $rules->name($locale)];
            }
        }
        usort($categories, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return new TeamAdPage(
            ads: array_map(fn (Listing $ad): TeamAd => $this->card($ad, $covers->get((int) $ad->cover_media_id), $locale), $ads),
            page: (int) $list->currentPage(),
            lastPage: (int) $list->lastPage(),
            total: (int) $list->total(),
            counts: $byStatus,
            categories: $categories,
        );
    }

    public function move(string $publicId, TeamAdMove $move, array $sellerIds, int $memberId, Locale $locale): TeamAdOutcome
    {
        $listing = self::find($publicId, $sellerIds);
        if ($listing === null) {
            return self::notFound($publicId, $locale);
        }
        try {
            $moved = $this->lifecycle->moveForTeam($listing, $move, $memberId, $sellerIds);
        } catch (ApiException $refused) {
            return TeamAdOutcome::failed($publicId, $refused->errorCode, (string) __($refused->getMessage(), $refused->params, $locale->value));
        }

        return TeamAdOutcome::done($publicId, $moved->status, $moved->price_minor, $moved->currency);
    }

    public function changePrice(string $publicId, string $typed, bool $confirmed, array $sellerIds, int $memberId, Locale $locale): TeamAdOutcome
    {
        $listing = self::find($publicId, $sellerIds);
        if ($listing === null) {
            return self::notFound($publicId, $locale);
        }
        if (! in_array($listing->status, self::PRICEABLE, true)) {
            return self::notPriceable($publicId, $locale);
        }
        $check = PriceCheck::of($typed, $confirmed, $this->categories->postingById($listing->category_id), $listing->ad_type, $listing->currency, $locale);
        if (! $check->passed()) {
            return TeamAdOutcome::failed($publicId, (string) $check->error, (string) $check->message);
        }
        $price = $check->price?->amountMinor;

        return DB::transaction(function () use ($listing, $sellerIds, $price, $publicId, $locale): TeamAdOutcome {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->first();
            if ($locked === null || ! in_array($locked->user_id, $sellerIds, true)) {
                return self::notFound($publicId, $locale);
            }
            if (! in_array($locked->status, self::PRICEABLE, true)) {
                return self::notPriceable($publicId, $locale);
            }
            if ($locked->price_minor === $price) {
                return TeamAdOutcome::done($publicId, $locked->status, $price, $locked->currency, changed: false);
            }

            $locked->price_minor = $price;
            $locked->quality_score = QualityScore::of($this->forms->formOf($locked->category_id), $locked->attribute_values, $locked->media_count, $locked->description, $price);
            $locked->save();
            self::carryIntoOpenChange($locked->id, $price);
            // It stays where it is with its new price: search and the ad page show it (K-3-02).
            event(new ListingUpdated($locked->id, $locked->public_id, $locked->user_id));

            return TeamAdOutcome::done($publicId, $locked->status, $price, $locked->currency);
        });
    }

    public function flag(string $publicId, AdFlag $flag, bool $on, array $sellerIds, Locale $locale): TeamAdOutcome
    {
        try {
            [$ad, $changed] = $this->flags->set($publicId, $flag, $on, $sellerIds);
        } catch (ApiException $refused) {
            return TeamAdOutcome::failed($publicId, $refused->errorCode, (string) __($refused->getMessage(), $refused->params, $locale->value));
        }

        return TeamAdOutcome::done($publicId, $ad->status, $ad->price_minor, $ad->currency, changed: $changed);
    }

    /**
     * The sellers' ads, drafts left out.
     *
     * @param  list<int>  $sellerIds
     * @return Builder<Listing>
     */
    private static function of(array $sellerIds): Builder
    {
        return Listing::query()->whereIn('user_id', $sellerIds === [] ? [0] : $sellerIds)->where('status', '!=', ListingStatus::Draft->value);
    }

    /**
     * @param  Builder<Listing>  $query
     * @param  list<int>  $sellerIds
     * @return Builder<Listing>
     */
    private function filtered(Builder $query, TeamAdFilter $filter, array $sellerIds): Builder
    {
        if ($filter->status !== null) {
            $query->where('status', $filter->status->value);
        }
        if ($filter->category !== null) {
            $query->where('category_id', $this->categories->posting($filter->category)->categoryId ?? 0);
        }
        if ($filter->sellerId !== null) {
            $query->where('user_id', in_array($filter->sellerId, $sellerIds, true) ? $filter->sellerId : 0);
        }
        $text = Text::normalize((string) $filter->text, singleLine: true);
        if ($text !== '') {
            $query->where('title', 'like', '%'.addcslashes($text, '%_\\').'%');
        }

        return $query;
    }

    private function card(Listing $ad, ?ListingMedia $cover, Locale $locale): TeamAd
    {
        $category = $this->categories->postingById($ad->category_id);
        $ended = $ad->expires_at !== null && $ad->expires_at->lessThanOrEqualTo(now());
        $moves = array_values(array_filter(TeamAdMove::cases(), static fn (TeamAdMove $move): bool => in_array($ad->status, $move->startsFrom(), true)
            && ! ($move === TeamAdMove::Resume && $ended)));

        return new TeamAd(
            publicId: $ad->public_id,
            slug: $ad->slug,
            sellerId: $ad->user_id,
            title: $ad->title,
            textLang: self::LANG[$ad->text_script ?? ''] ?? null,
            status: $ad->status,
            held: $ad->held_at !== null,
            categorySlug: $category->slug ?? '',
            categoryPath: $category?->pathIn($locale) ?? [],
            adType: $ad->ad_type,
            priceMinor: $ad->price_minor,
            currency: $ad->currency,
            pricePeriod: $ad->price_period,
            coverUrl: $cover === null ? null : $this->photos->link($cover, 'thumb'),
            expiresAt: $ad->expires_at,
            publishedAt: $ad->published_at,
            updatedAt: $ad->updated_at,
            moves: $moves,
            priceable: in_array($ad->status, self::PRICEABLE, true),
            reserved: $ad->reserved_at !== null,
            autoRenew: $ad->auto_renew,
            reservable: AdFlags::switchable($ad, AdFlag::Reserved),
            autoRenewable: AdFlags::switchable($ad, AdFlag::AutoRenew),
        );
    }

    /** @param  list<int>  $sellerIds */
    private static function find(string $publicId, array $sellerIds): ?Listing
    {
        return self::of($sellerIds)->where('public_id', $publicId)->first();
    }

    /** A change the seller has open on the ad keeps the new price (K-2-14: one draft per ad). */
    private static function carryIntoOpenChange(int $listingId, ?int $price): void
    {
        $draft = ListingDraft::query()->where('listing_id', $listingId)->first();
        if ($draft === null || ! isset($draft->payload['details'])) {
            return;
        }
        $payload = $draft->payload;
        $payload['details']['price_minor'] = $price;
        $payload['details']['price_confirmed'] = true;
        $draft->payload = $payload;
        $draft->save();
    }

    private static function notFound(string $publicId, Locale $locale): TeamAdOutcome
    {
        return TeamAdOutcome::failed($publicId, 'not_found', (string) __('errors.not_found', [], $locale->value));
    }

    private static function notPriceable(string $publicId, Locale $locale): TeamAdOutcome
    {
        return TeamAdOutcome::failed($publicId, 'price_not_changeable', (string) __('listings::errors.price_not_changeable', [], $locale->value));
    }
}
