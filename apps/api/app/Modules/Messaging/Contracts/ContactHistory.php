<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

use Carbon\CarbonImmutable;

/**
 * Who was in contact with whom about which ad (K-5-09, BR12), for reviews: a review is allowed
 * only between accounts that were in contact about that ad. A chat counts once both sides wrote;
 * a number or WhatsApp shown counts when the member was signed in (a guest's reveal names no one).
 */
interface ContactHistory
{
    /** The member's earliest proof of contact about the ad, a chat before a reveal; null: none. */
    public function proofOf(int $memberId, int $listingId): ?ContactProof;

    /**
     * The ads the member was in contact about since `since`, one proof each, the latest contact
     * first.
     *
     * @return list<ContactProof>
     */
    public function contactedSince(int $memberId, CarbonImmutable $since, int $limit): array;
}
