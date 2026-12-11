<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;
use Illuminate\Validation\ValidationException;

/**
 * Editing categories and the fields of their posting forms for the back office (K-1-20,
 * ADM-01, 07 §8; `catalogue.manage`).
 *
 * A category's key, slug and parent never change after it is made: ads, links and search refer
 * to them. Names, order, status, its icon on the website (one of CategoryIcons, chosen, never
 * drawn here) and the rules of 07 §6 can. A new category starts hidden, so it
 * can be set up before sellers see it. Prices are whole rupees here and minor units in the
 * database. Every change is in the audit log and clears the cached tree and forms.
 *
 * @phpstan-type CategoryRowData array{id: int, key: string, slug: string, depth: int, name_en: string, name_si: string, name_ta: string, status: string, ad_types: list<string>, review_mode: string, fields: int}
 * @phpstan-type FieldData array{id: int, attribute_id: int, attribute_key: string, label: string, type: string, group: string, position: int, required_for_types: list<string>, is_filterable: bool, is_sortable: bool, show_on_card: bool, validation: array<string, int|float|string>|null, options_subset: list<string>|null, status: string}
 * @phpstan-type CategoryData array{id: int, key: string, slug: string, parent: array{id: int, name: string}|null, name_en: string, name_si: string, name_ta: string, icon: string|null, position: int, status: string, allowed_ad_types: list<string>, review_mode: string, required_verification: string, price_required: bool, price_min: int|null, price_max: int|null, free_active_ads_private: int|null, ad_lifetime_days: int, photo_min: int, photo_max: int, safety_notice_id: int|null, children: int, fields: list<FieldData>}
 */
interface CategoryEditor
{
    /** Cards may show at most this many fields (07 §2.3). */
    public const int MAX_ON_CARD = 3;

    /**
     * In tree order (each top-level category followed by its subcategories). Searches names,
     * key and slug. Filters: `top` (a top-level key: it and its subcategories), `status`.
     *
     * @return TableResult<CategoryRowData>
     */
    public function table(TableQuery $query): TableResult;

    /** @return CategoryData|null */
    public function find(int $id): ?array;

    /**
     * What the forms offer: top-level categories (possible parents), safety notices, the
     * attributes that can be added to a form, and the icons a category can show (named in the
     * staff member's language).
     *
     * @return array{parents: list<array{id: int, key: string, name: string}>, safety_notices: list<array{id: int, key: string, name: string}>, attributes: list<array{id: int, key: string, label: string, type: string}>, icons: list<array{key: string, label: string, view_box: string, shapes: list<array<string, string>>}>}
     */
    public function choices(): array;

    /**
     * Makes a hidden category under a top-level one (or a new top-level one), with the parent's
     * rules, and optionally a copy of another category's fields.
     *
     * @param  array<string, mixed>  $input  parent_id, key (the last part, e.g. electric_scooters), slug, name_en, name_si, name_ta, copy_fields_from
     *
     * @throws ValidationException
     */
    public function create(array $input, int $staffId): int;

    /**
     * @param  array<string, mixed>  $input  name_*, icon (a key of CategoryIcons, or null for none; left out: kept), position, status, allowed_ad_types, review_mode, required_verification, price_required, price_min, price_max, free_active_ads_private, ad_lifetime_days, photo_min, photo_max, safety_notice_id
     *
     * @throws ValidationException
     */
    public function update(int $id, array $input, int $staffId): void;

    /**
     * Adds an attribute to a category's form, at the end (or brings a retired one back).
     *
     * @throws ValidationException
     */
    public function addField(int $categoryId, int $attributeId, int $staffId): int;

    /**
     * @param  array<string, mixed>  $input  group, required_for_types, is_filterable, is_sortable, show_on_card, min, max, status
     *
     * @throws ValidationException
     */
    public function updateField(int $fieldId, array $input, int $staffId): void;

    /** Moves a field one place up or down in its form. */
    public function moveField(int $fieldId, bool $up, int $staffId): void;

    /** The category a field belongs to, or null. */
    public function categoryOfField(int $fieldId): ?int;
}
