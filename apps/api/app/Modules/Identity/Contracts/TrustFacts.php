<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * Trust facts about members (K-4-09, TRS-05), for the ad page, the ad cards, the chat header and
 * the seller's profile: the same facts wherever a buyer meets a seller.
 *
 * The reply facts are computed by Messaging from its conversations every night and recorded here,
 * where every module that shows a member can read them.
 */
interface TrustFacts
{
    /**
     * The facts of these members, by id; a member who no longer exists is left out.
     *
     * @param  list<int>  $memberIds
     * @return array<int, MemberFacts>
     */
    public function of(array $memberIds): array;

    /**
     * Replaces every member's reply facts with these (a member left out has none).
     *
     * @param  array<int, ReplyFacts>  $replies  by member id
     */
    public function recordReplies(array $replies): void;
}
