<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * Who works for a business (K-5-02, BIZ-03): the managers and agents of a business's team, as
 * Identity knows them. Business decides who joins and leaves and says so here; Identity then shows
 * the business's "Verified business" badge on their ads, profile and chats (TrustFacts), and
 * announces each change (MemberAffiliationChanged), so their ads follow.
 *
 * A business's owner is not "affiliated": their business is the one their own verification names.
 */
interface Affiliations
{
    /** The business this member works for as a manager or an agent; null when none. */
    public function businessOf(int $memberId): ?int;

    /**
     * The member now works for this business: they sell as a trader (07 §2.5) and show its badge
     * while it is verified. Announced. Nothing happens when they already work for it.
     */
    public function join(int $memberId, int $businessId): void;

    /**
     * The member no longer works for a business (they left, were removed, or the business closed).
     * They sell as a private person again, unless staff once verified a business of their own.
     * Announced. Nothing happens when they worked for none.
     */
    public function leave(int $memberId): void;

    /**
     * The managers and agents of the business this member owns (the one their verification
     * names), by id; empty for anyone else.
     *
     * @return list<int>
     */
    public function teamOf(int $ownerId): array;

    /** The owner of the business this member works for (by its verification); null when none. */
    public function ownerOf(int $memberId): ?int;
}
