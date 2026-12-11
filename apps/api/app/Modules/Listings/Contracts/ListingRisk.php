<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

use Carbon\CarbonImmutable;

/**
 * What the risk rules (Trust, K-2-17) read about an ad and its seller's other ads, and where they
 * put it in the moderation queues. Nothing here changes what an ad says or its status: approval
 * goes through ListingLifecycle.
 */
interface ListingRisk
{
    /** The ad, while it waits for review; null once decided, or when there is none. */
    public function submitted(int $listingId): ?SubmittedAd;

    /** How many new ads the seller sent for review since then (this one included, if new). */
    public function newAdsSince(int $sellerId, CarbonImmutable $since): int;

    /** Whether another ad of the seller has been live before. */
    public function publishedBefore(int $sellerId, int $exceptListingId): bool;

    /** How many of the seller's other ads staff removed since then. */
    public function removedSince(int $sellerId, CarbonImmutable $since, int $exceptListingId): int;

    /**
     * Puts an ad waiting for review in a queue, with its risk score (0–100). Does nothing once
     * the ad is decided.
     */
    public function rank(int $listingId, int $score, ReviewQueue $queue): void;
}
