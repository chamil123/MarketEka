<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * Finds where to post from a word the seller types (09 §5.5 step 1): category names, and the
 * options of fields that identify an item, in any of the three languages and their aliases.
 *
 * Which fields identify an item is read from the data, never from category keys: a field that
 * another field depends on (a brand), and a field that depends on another (a model).
 */
interface CategorySuggestions
{
    /** @return list<CategorySuggestion> best first */
    public function suggest(string $query, int $limit = 8): array;

    /**
     * Every word the suggester knows, once: the categories' names and the identifying options
     * (brands, models) in the three languages, with their other spellings, in lower case. Search
     * corrects a misspelt word to the nearest of them (K-3-10).
     *
     * @return list<string>
     */
    public function terms(): array;
}
