<?php

declare(strict_types=1);

namespace App\Modules\Catalogue\Contracts;

/**
 * Categories as other modules need them: the rules of posting in one (Listings), and the
 * categories under another (limits per top category, browsing).
 */
interface Categories
{
    /** A category of the default market by its web address ("cars"), open or not. */
    public function posting(string $slug): ?PostingRules;

    /** Any category by id, whatever its status: existing ads keep their category's rules. */
    public function postingById(int $id): ?PostingRules;

    /**
     * The category and every category below it.
     *
     * @return list<int>
     */
    public function withDescendants(int $categoryId): array;

    /**
     * The top categories (Vehicles, Property), open or not, in their order: the groups a price
     * can be set for (Billing, K-6-01).
     *
     * @return list<PostingRules>
     */
    public function tops(): array;
}
