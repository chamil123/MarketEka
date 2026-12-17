<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Modules\Catalogue\Contracts\AdType;
use App\Shared\Http\ApiException;
use App\Shared\I18n\Locale;

/**
 * Drafts made from the rows of a stock file (K-5-06, LST-12), for Business's import.
 *
 * A row holds what the posting wizard's details and place steps ask for, as text: a title, a
 * description, a price as people type it, the place by name, and the category's own fields (a
 * choice by its name in any of the three languages). It is checked by the wizard's own rules, and
 * a right row becomes a draft of the member, with their verified numbers as the contact. A draft is
 * not an ad: the member adds its photos and posts it, and it is reviewed like any other. Nothing
 * here publishes anything.
 */
interface BulkDrafts
{
    /**
     * The member may post this kind of ad in the category now: the same checks as the wizard's
     * first step.
     *
     * @throws ApiException as GET /posting/quote
     */
    public function mayPost(int $memberId, string $categorySlug, AdType $adType): void;

    /**
     * The columns a file for this category and kind of ad may have, the fixed ones first.
     *
     * @return list<BulkColumn>
     *
     * @throws ApiException category_not_found
     */
    public function columns(string $categorySlug, AdType $adType, Locale $locale): array;

    /**
     * Reads a file's headings: for each, the key of the column it names (by its key or by its
     * name in any language), or null when it names none.
     *
     * @param  list<string>  $headings
     * @return list<string|null>
     */
    public function headings(string $categorySlug, AdType $adType, array $headings): array;

    /**
     * Checks one row, saving nothing.
     *
     * @param  array<string, string>  $cells  column key => the cell's text
     */
    public function check(int $memberId, string $categorySlug, AdType $adType, array $cells, Locale $locale): BulkDraftOutcome;

    /**
     * Checks one row again and, when it is right, makes the member's draft from it.
     *
     * @param  array<string, string>  $cells
     */
    public function create(int $memberId, string $categorySlug, AdType $adType, array $cells, Locale $locale): BulkDraftOutcome;
}
