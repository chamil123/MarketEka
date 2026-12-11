<?php

declare(strict_types=1);

namespace App\Modules\Listings\Actions;

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Identity\Contracts\MemberKind;
use App\Modules\Listings\Contracts\ListingStatus;
use App\Modules\Listings\Contracts\PhotoStatus;
use App\Modules\Listings\Events\ListingUpdated;
use App\Modules\Listings\Models\Listing;
use App\Modules\Listings\Models\ListingDraft;
use App\Modules\Listings\Models\ListingMedia;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Step 5 of the posting wizard (K-2-08; 09 §5.5): a finished draft becomes an ad, sent for
 * review. Everything is checked again, because time has passed since each step was saved:
 *
 *   - the member may still post here (Posting::recheck: the category, the terms, the limit);
 *   - every step is done: enough ready photos, none still being checked, the details, the place;
 *   - the values still fit the category's form (staff may have changed it);
 *   - it does not repeat another of the member's ads (DuplicateAds, K-2-16).
 *
 * Then, in one transaction, the ad is written with its fixed columns, the ready photos move to
 * it (the first is the cover), the draft and its other photos go, and the ad is sent for review
 * through the status machine. Review mode decides the rest: at launch a person approves every ad
 * (risk rules that approve on their own come with K-2-17).
 */
final class SubmitDraft
{
    /**
     * Fields whose value also fills a column of the ad, for filters and cards (11 §5's fixed
     * facets): the field's key => the column. Read by key, the same in every category. What a
     * price is for has two fields in the catalogue: `rent_period` (property: night, day, month,
     * year) and `rate_period` (vehicle rentals: hour, day, week, month, km).
     */
    private const array COLUMNS = ['condition' => 'condition', 'rent_period' => 'price_period', 'rate_period' => 'price_period'];

    /**
     * What the price is for (K-2-10): the value of the draft's `rent_period` or `rate_period`,
     * the same one the ad's price_period column gets when it is posted. Null for a sale.
     *
     * @param  array<string, mixed>  $values  the draft's values, by field key
     */
    public static function pricePeriod(array $values): ?string
    {
        foreach (self::COLUMNS as $field => $column) {
            if ($column === 'price_period' && is_scalar($values[$field] ?? null)) {
                return (string) $values[$field];
            }
        }

        return null;
    }

    public function __construct(
        private readonly Posting $posting,
        private readonly AttributeRules $forms,
        private readonly Places $places,
        private readonly Markets $markets,
        private readonly DraftPhotos $photos,
        private readonly DuplicateAds $duplicates,
        private readonly ListingStateMachine $lifecycle,
    ) {}

    /**
     * The steps not done yet: photos (fewer ready than the category needs), details, place
     * (place and contact).
     *
     * @return list<string>
     */
    public function missing(ListingDraft $draft): array
    {
        $ready = $draft->media->filter(static fn (ListingMedia $media): bool => $media->status === PhotoStatus::Ready)->count();

        return array_keys(array_filter([
            'photos' => $ready < $this->photos->rules($draft)['min'],
            'details' => ! isset($draft->payload['details']),
            'place' => ! isset($draft->payload['place'], $draft->payload['contact']),
        ]));
    }

    /**
     * @throws ApiException as GET /posting/quote; draft_incomplete (422); photos_processing (409); duplicate_ad (409)
     * @throws ValidationException details.values.<field> when a value no longer fits the form
     */
    public function submit(ListingDraft $draft): Listing
    {
        [$rules, $member] = $this->posting->recheck($draft->user_id, $draft->category_id, $draft->ad_type, $draft->listing_id);
        $draft->unsetRelation('media');

        if ($draft->media->contains(static fn (ListingMedia $media): bool => $media->status === PhotoStatus::Uploaded)) {
            throw new ApiException('photos_processing', 'listings::errors.photos_processing', 409);
        }
        $missing = $this->missing($draft);
        if ($missing !== []) {
            $fields = array_combine($missing, array_map(static fn (string $step): array => [(string) __("listings::errors.missing_{$step}")], $missing));

            throw new ApiException('draft_incomplete', 'listings::errors.draft_incomplete', 422, fields: $fields);
        }

        $payload = $draft->payload;
        $details = (array) ($payload['details'] ?? []);
        $place = (array) ($payload['place'] ?? []);
        $contact = (array) ($payload['contact'] ?? []);

        $form = $this->forms->formOf($draft->category_id) ?? throw new ApiException('category_not_found', 'listings::errors.category_not_found', 404);
        $check = $this->forms->check($form, $draft->ad_type, (array) ($payload['attributes'] ?? []), Locale::current());
        if ($check->errors !== []) {
            throw ValidationException::withMessages(array_combine(
                array_map(static fn (string $field): string => "details.values.{$field}", array_keys($check->errors)),
                array_values($check->errors),
            ));
        }

        $public = [];
        $private = [];
        foreach ($check->values as $key => $value) {
            if ($form->field((string) $key)->private ?? false) {
                $private[$key] = $value;
            } else {
                $public[$key] = $value;
            }
        }

        $title = (string) ($details['title'] ?? '');
        $price = isset($details['price_minor']) ? (int) $details['price_minor'] : null;
        $ready = $draft->media->filter(static fn (ListingMedia $media): bool => $media->status === PhotoStatus::Ready)->values();
        $titleHash = DuplicateAds::titleHash($draft->category_id, $title);

        $repeated = $this->duplicates->find($draft->user_id, $draft->category_id, $titleHash, $price, $ready->pluck('phash')->filter()->map(static fn (mixed $hash): string => (string) $hash)->values()->all(), $draft->listing_id);
        if ($repeated !== null) {
            throw new ApiException('duplicate_ad', 'listings::errors.duplicate_ad', 409, params: ['title' => $repeated->title]);
        }

        $city = $this->places->find((int) ($place['city_id'] ?? 0));
        $district = $this->places->find((int) ($place['district_id'] ?? 0));
        $verified = $member->verifiedPhones;
        // Only numbers the member still holds, verified (BR5).
        $phoneIds = array_values(array_filter(array_map('intval', (array) ($contact['phone_ids'] ?? [])), static fn (int $id): bool => isset($verified[$id])));
        $market = $this->markets->default();

        $columns = ['condition' => null, 'price_period' => null];
        foreach (self::COLUMNS as $field => $column) {
            $value = $check->values[$field] ?? null;
            if (is_scalar($value)) {
                $columns[$column] = (string) $value;
            }
        }

        // What the seller wrote and chose: the same for a new ad and for a change to one.
        $content = [
            'title' => $title,
            'description' => (string) ($details['description'] ?? ''),
            'text_script' => $details['text_script'] ?? null,
            'slug' => self::slug($title, $rules->slug),
            'price_minor' => $price,
            'is_negotiable' => (bool) ($details['negotiable'] ?? false),
            ...$columns,
            'province_id' => $district?->parentId,
            'district_id' => $district?->id,
            'city_id' => $city?->id,
            // The town's point, never the seller's own (12: approximate location).
            'lat' => $city?->lat,
            'lng' => $city?->lng,
            'attribute_values' => $public,
            'private_values' => $private === [] ? null : $private,
            'contact_phone_ids' => $phoneIds,
            'allow_chat' => true,
            'allow_whatsapp' => $phoneIds !== [] && (bool) ($contact['whatsapp'] ?? false),
            'content_hash' => $titleHash,
            'quality_score' => QualityScore::of($form, $public, $ready->count(), (string) ($details['description'] ?? ''), $price),
        ];

        if ($draft->listing_id !== null) {
            return $this->applyChange($draft, $content, $ready);
        }

        return DB::transaction(function () use ($draft, $member, $market, $content, $ready): Listing {
            $listing = Listing::query()->create([
                'market_id' => $market->id,
                'user_id' => $draft->user_id,
                'category_id' => $draft->category_id,
                'ad_type' => $draft->ad_type,
                'currency' => $market->currency->code,
                'seller_kind' => $member->kind === MemberKind::Trader ? 'trader' : 'private',
                ...$content,
                'status' => ListingStatus::Draft,
                'media_count' => $ready->count(),
            ]);
            self::attachPhotos($listing, $ready);

            // What is left of the draft: rejected photos, and the draft itself.
            $this->photos->discardAll($draft);
            $draft->delete();

            return $this->lifecycle->submit($listing, $draft->user_id);
        });
    }

    /**
     * Applies a change to an ad (K-2-14). A returned ad goes back to review (fix and resubmit).
     * A live or paused ad goes back to review when its text, photos, fields or place changed;
     * a new price, "negotiable" or contact choice shows at once [A].
     *
     * @param  array<string, mixed>  $content
     * @param  Collection<int, ListingMedia>  $ready
     *
     * @throws ApiException not_found, edit_not_allowed (409: the ad is no longer one that can change)
     */
    private function applyChange(ListingDraft $draft, array $content, Collection $ready): Listing
    {
        return DB::transaction(function () use ($draft, $content, $ready): Listing {
            $listing = Listing::query()->whereKey($draft->listing_id)->where('user_id', $draft->user_id)->lockForUpdate()->first()
                ?? throw new ApiException('not_found', 'errors.not_found', 404);
            if (! EditListing::editable($listing)) {
                throw new ApiException('edit_not_allowed', 'listings::errors.edit_not_allowed', 409);
            }

            $before = self::reviewed($listing->only(array_keys($content)), ListingMedia::query()->where('listing_id', $listing->id)->pluck('id')->all());

            // Photos the seller took out of the change leave the ad now, with their files.
            $removed = array_map('intval', (array) ($draft->payload['removed_media'] ?? []));
            foreach (ListingMedia::query()->where('listing_id', $listing->id)->whereIn('id', $removed === [] ? [0] : $removed)->get() as $media) {
                $media->delete();
            }
            $listing->fill([...$content, 'media_count' => $ready->count()]);
            self::attachPhotos($listing, $ready);

            $after = self::reviewed($content, $ready->pluck('id')->all());
            $this->photos->discardAll($draft);
            $draft->delete();

            if ($listing->status === ListingStatus::Returned || $before !== $after) {
                return $this->lifecycle->submit($listing, $draft->user_id);
            }
            // It stays where it is with its new price or contact choice: search shows the change (K-3-02).
            event(new ListingUpdated($listing->id, $listing->public_id, $listing->user_id));

            return $listing;
        });
    }

    /**
     * @param  Collection<int, ListingMedia>  $ready
     */
    private static function attachPhotos(Listing $listing, Collection $ready): void
    {
        foreach ($ready->values() as $position => $media) {
            $media->fill(['listing_id' => $listing->id, 'draft_id' => null, 'position' => $position])->save();
        }
        $listing->cover_media_id = $ready->first()?->id;
        $listing->save();
    }

    /**
     * What staff review of an ad, as one value: its text, fields, place and photos (not their
     * order), but not its price or how to reach the seller.
     *
     * @param  array<string, mixed>  $content
     * @param  array<int, mixed>  $photoIds
     */
    private static function reviewed(array $content, array $photoIds): string
    {
        $values = (array) ($content['attribute_values'] ?? []);
        $private = (array) ($content['private_values'] ?? []);
        ksort($values);
        ksort($private);
        $photos = array_map('intval', $photoIds);
        sort($photos);

        return hash('sha256', (string) json_encode([
            (string) ($content['title'] ?? ''),
            (string) ($content['description'] ?? ''),
            $values,
            $private,
            (int) ($content['district_id'] ?? 0),
            (int) ($content['city_id'] ?? 0),
            $photos,
        ]));
    }

    /** The ad's web address part (/{lang}/ad/{slug}-{id}): the title in Latin letters, or the category's. */
    private static function slug(string $title, string $fallback): string
    {
        $slug = Str::limit(Str::slug($title), 80, '');

        return strlen($slug) >= 3 ? rtrim($slug, '-') : $fallback;
    }
}
