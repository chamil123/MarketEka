<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Shared\I18n\Locale;
use Carbon\CarbonImmutable;

/**
 * A member as other modules see them: what they are (private or trader), whether they may act,
 * the phone numbers they proved they control (the only numbers allowed on ads, BR5), the name
 * they show, and since when they have an account (for moderators, K-2-20).
 */
final readonly class MemberData
{
    /**
     * @param  array<int, string>  $verifiedPhones  phone id => E.164 number, the primary first
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public MemberKind $kind,
        public MemberStatus $status,
        public array $verifiedPhones,
        public ?string $displayName = null,
        public ?CarbonImmutable $memberSince = null,
        /** No new ads until then (strikes, K-2-21); null: none. */
        public ?CarbonImmutable $postingBlockedUntil = null,
        /** The language they read Marketeka in, for messages to them (K-2-22). */
        public Locale $locale = Locale::English,
        /** Their email address, once verified; null otherwise (K-2-22: notices by email). */
        public ?string $verifiedEmail = null,
    ) {}

    /** The member may not post new ads now (a block from strikes that has not ended). */
    public function postingBlocked(): bool
    {
        return $this->postingBlockedUntil !== null && $this->postingBlockedUntil->isFuture();
    }

    /** The account is younger than this many days: a new member (K-4-05, K-4-07). */
    public function joinedWithin(int $days): bool
    {
        return $this->memberSince !== null && $this->memberSince->greaterThan(now()->subDays($days));
    }

    public function isActive(): bool
    {
        return $this->status === MemberStatus::Active;
    }

    public function hasVerifiedPhone(): bool
    {
        return $this->verifiedPhones !== [];
    }

    /** The id of one of the member's verified numbers, or null when the number is not theirs. */
    public function phoneId(PhoneNumber $phone): ?int
    {
        $id = array_search($phone->e164, $this->verifiedPhones, true);

        return $id === false ? null : $id;
    }
}
