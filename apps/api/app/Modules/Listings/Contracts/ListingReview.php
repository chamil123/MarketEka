<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use App\Shared\I18n\Locale;
use App\Shared\Table\TableQuery;
use App\Shared\Table\TableResult;

/**
 * Ads as moderators see them (K-2-19, K-2-20): the queue of ads waiting for review, and one ad
 * with everything buyers will see, its history and its seller's. For reading only: decisions go
 * through ListingLifecycle, and nothing here changes an ad (BR6).
 *
 * The order of work (MODERATION.md §2, K-2-17): ads held by the risk rules, and those the rules
 * have not looked at yet, then first ads of new sellers, then the rest; in each, the longest
 * waiting first.
 */
interface ListingReview
{
    /**
     * Ads waiting for review. Search: the title. Filter: `queue` (a ReviewQueue value). Sort:
     * `priority` (the order of work, the default), `submitted_at`, `price`.
     *
     * @return TableResult<array{id: string, title: string, category: string, price_minor: int|null, currency: string, photo_count: int, submitted_at: string|null, review_mode: string, seller_kind: string, review_queue: string|null, risk_score: int|null}>
     */
    public function queue(TableQuery $query, Locale $locale): TableResult;

    /** How many ads are waiting for review. */
    public function waiting(): int;

    /**
     * One ad for review, or null when there is none with that id. `listing_id` is for other
     * modules' records of the ad (the risk events); pages use `id`.
     *
     * @return array{
     *     id: string, listing_id: int, status: string, title: string, description: string, ad_type: string, category: list<string>,
     *     price: array{amount_minor: int, currency: string}|null, price_period: string|null, negotiable: bool,
     *     place: string|null, facts: list<array{field: string, label: string}>, photos: list<array{full: string|null, thumb: string|null}>,
     *     contact: array{phones: list<string>, whatsapp: bool},
     *     seller: array{id: int, public_id: string, name: string|null, kind: string, status: string, locale: string, since: string|null, ads: array<string, int>, decisions: list<array{at: string, status: string, rule_code: string|null, title: string}>},
     *     history: list<array{status: string, at: string, actor: string, rule_code: string|null, note: string|null}>,
     *     submitted_at: string|null, review_mode: string, review_queue: string|null, risk_score: int|null
     * }|null
     */
    public function review(string $publicId, Locale $locale): ?array;

    /** The next ad to review in the order of work, other than this one. */
    public function next(?string $exceptPublicId = null): ?string;
}
