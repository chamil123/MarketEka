<?php

declare(strict_types=1);

namespace App\Modules\Search\Actions;

use App\Modules\Catalogue\Contracts\AttributeRules;
use App\Modules\Catalogue\Contracts\AttributeType;
use App\Modules\Catalogue\Contracts\Categories;
use App\Modules\Catalogue\Contracts\CategoryForm;
use App\Modules\Catalogue\Contracts\Markets;
use App\Modules\Catalogue\Contracts\Place;
use App\Modules\Catalogue\Contracts\Places;
use App\Modules\Listings\Contracts\SearchableAd;

/**
 * An ad as the index holds it (10 §7 "index document", K-3-01). Three searchable fields, each in
 * the romanised key, so one query finds an ad in any of the three scripts:
 *
 *   key_title   the title
 *   key_labels  what the catalogue says about it, in en, si and ta: the category and the ones
 *               above it, the town, district and province with their other names (Mahanuwara
 *               for Kandy), the chosen options ("Toyota", "Hybrid")
 *   key_text    the description (its first `description_chars`) and short text fields
 *
 * The other fields filter, sort and show the card without asking MySQL: category, ad type,
 * condition, seller kind, places, price (minor units), `attr.<field>` for the category's fields
 * (a multi-select as a list, a measure in its first unit), `_geo`, published time (Unix seconds)
 * and day (`fresh_day`, 20261130 in the market's time zone: ranking, K-3-08), quality score, cover
 * photo. Nothing private: no private field, number, email or seller.
 */
final class AdDocuments
{
    /** @var array<int, Place|null> places by id, for one run (a rebuild reads each many times) */
    private array $places = [];

    public function __construct(
        private readonly Categories $categories,
        private readonly AttributeRules $forms,
        private readonly Places $placeDirectory,
        private readonly Markets $markets,
    ) {}

    /** @return array<string, mixed> */
    public function of(SearchableAd $ad): array
    {
        $category = $this->categories->postingById($ad->categoryId);
        $form = $this->forms->formOf($ad->categoryId);
        [$attributes, $labels, $texts] = self::values($form, $ad->values);

        foreach ($category->path ?? [] as $names) {
            $labels = [...$labels, ...array_values($names)];
        }
        foreach ([$ad->cityId, $ad->districtId, $ad->provinceId] as $placeId) {
            $place = $placeId === null ? null : $this->place($placeId);
            $labels = [...$labels, ...array_values($place->names ?? []), ...$place->aliases ?? []];
        }

        $document = [
            'id' => $ad->listingId,
            'public_id' => $ad->publicId,
            'title' => $ad->title,
            'key_title' => SearchKey::of($ad->title),
            'key_labels' => SearchKey::of(implode(' ', array_unique($labels))),
            'key_text' => mb_substr(SearchKey::of(implode(' ', [$ad->description, ...$texts])), 0, (int) config('search.description_chars')),
            'script' => $ad->textScript,
            'category_id' => $ad->categoryId,
            'top_category_id' => $category->topCategoryId ?? $ad->categoryId,
            'ad_type' => $ad->adType->value,
            'condition' => $ad->condition,
            'seller_kind' => $ad->sellerKind,
            'province_id' => $ad->provinceId,
            'district_id' => $ad->districtId,
            'city_id' => $ad->cityId,
            'price_minor' => $ad->priceMinor,
            'currency' => $ad->currency,
            'price_period' => $ad->pricePeriod,
            'negotiable' => $ad->negotiable,
            'published_at' => $ad->publishedAt?->getTimestamp(),
            // Published, or bumped since (K-6-06): the "newest" order and the day it is fresh for.
            'listed_at' => $ad->listedAt()?->getTimestamp(),
            'fresh_day' => $ad->listedAt() === null ? null : (int) $ad->listedAt()->setTimezone($this->markets->default()->timezone)->format('Ymd'),
            // Paid placements, until then (Unix seconds; 0: none). Compared with the time of the search.
            'top_until' => $ad->topUntil?->getTimestamp() ?? 0,
            'urgent_until' => $ad->urgentUntil?->getTimestamp() ?? 0,
            'featured_until' => $ad->featuredUntil?->getTimestamp() ?? 0,
            'quality' => $ad->qualityScore,
            'cover_media_id' => $ad->coverMediaId,
            'media_count' => $ad->mediaCount,
        ];
        if ($attributes !== []) {
            $document['attr'] = $attributes;
        }
        if ($ad->lat !== null && $ad->lng !== null) {
            $document['_geo'] = ['lat' => $ad->lat, 'lng' => $ad->lng];
        }

        return $document;
    }

    /**
     * The field values to filter on, the option labels to search, and the short texts to search.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: array<string, mixed>, 1: list<string>, 2: list<string>}
     */
    private static function values(?CategoryForm $form, array $values): array
    {
        $attributes = [];
        $labels = [];
        $texts = [];

        foreach ($values as $key => $value) {
            $field = $form?->field((string) $key);
            if ($field === null || $field->private) {
                continue; // a value the form no longer has, or one the public does not see
            }

            switch ($field->type) {
                case AttributeType::Select:
                case AttributeType::DependentSelect:
                case AttributeType::Multiselect:
                    $chosen = array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', is_array($value) ? $value : [$value]);
                    $attributes[$field->key] = $field->type === AttributeType::Multiselect ? $chosen : $chosen[0];
                    foreach ($chosen as $v) {
                        $labels = [...$labels, ...array_values($field->option($v)->labels ?? [])];
                    }
                    break;
                case AttributeType::Boolean:
                    $attributes[$field->key] = (bool) $value;
                    if ($value === true) {
                        $labels = [...$labels, ...array_values($field->labels)];
                    }
                    break;
                case AttributeType::Integer:
                case AttributeType::Decimal:
                case AttributeType::Year:
                    $number = is_array($value) ? ($value['base'] ?? null) : $value;
                    if (is_int($number) || is_float($number)) {
                        $attributes[$field->key] = $number;
                    }
                    break;
                case AttributeType::Date:
                    if (is_string($value)) {
                        $attributes[$field->key] = $value;
                    }
                    break;
                case AttributeType::Text:
                    if (is_string($value)) {
                        $texts[] = $value;
                    }
                    break;
                case AttributeType::Location:
                    break; // the ad's point is `_geo`
            }
        }

        return [$attributes, $labels, $texts];
    }

    private function place(int $id): ?Place
    {
        if (! array_key_exists($id, $this->places)) {
            $this->places[$id] = $this->placeDirectory->find($id);
        }

        return $this->places[$id];
    }
}
