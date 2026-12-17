<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Carbon\CarbonImmutable;

/**
 * What others are shown about a member (K-4-09, TRS-05; 05 §E layer 4 "facts, not a promise"):
 * whether they proved a phone number, since when they have an account, and how they answer
 * buyers. `replies` is null until the member has enough conversations for it to mean something,
 * and while the `reply_facts` flag is off. `verifiedBusiness` is the name of the business staff
 * verified from its papers (K-5-01): the member's own, or the one whose team they work for
 * (K-5-02, while its owner's account is active); null for anyone else and while
 * `business_accounts` is off. `shop` is then the public id of that business's owner: its shop
 * page's address (/shop/{id}, K-5-03). `identityChecked`: staff checked the member's identity
 * paper (K-5-10); false for anyone else and while `identity_verification` is off. It says what
 * was checked, never that the member is safe (05 §E).
 */
final readonly class MemberFacts
{
    public function __construct(
        public int $memberId,
        public bool $phoneVerified,
        public ?CarbonImmutable $memberSince,
        public ?ReplyFacts $replies,
        public ?string $verifiedBusiness = null,
        public ?string $shop = null,
        public bool $identityChecked = false,
    ) {}
}
