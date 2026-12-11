<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\I18n\Locale;

/**
 * The attribute type system and validation engine (K-1-21, 07 §2, §5): one set of rules for the
 * posting form, the search filters and the API.
 *
 * Listings checks an ad's values with check() before saving; Search reads filters with filters();
 * the website asks the API (`POST /categories/{slug}/form/check`), and the back office's form
 * preview uses the same check. Nothing about a category is coded: it all comes from its form.
 */
interface AttributeRules
{
    /** The form of an open category, by its web address. */
    public function form(string $slug): ?CategoryForm;

    /** The form of any category, open or not (the back office's preview). */
    public function formOf(int $categoryId): ?CategoryForm;

    /**
     * Checks values for an ad of this type. Fields hidden by `visible_when` are ignored; required
     * fields follow the ad type and `required_unless`; a dependent choice must belong to the
     * chosen parent; numbers are in range in the field's stored unit; text is normalised.
     * Messages are in `$locale` (default: the request's language).
     *
     * @param  array<string, mixed>  $values  field key => value as typed or chosen
     */
    public function check(CategoryForm $form, AdType $adType, array $values, ?Locale $locale = null): FormCheck;

    /**
     * Reads the filters of a results page from its query string: `fuel=petrol,diesel`,
     * `year_made_min=2015&year_made_max=2020`, `land_size_min=1&land_size_unit=acre`, `exchange=1`.
     * Only fields marked filterable count; unknown values are dropped, never an error.
     *
     * @param  array<string, mixed>  $query
     * @return list<FieldFilter>
     */
    public function filters(CategoryForm $form, array $query): array;
}
