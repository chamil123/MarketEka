<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

use Carbon\CarbonImmutable;

/**
 * Proof that a member was in contact with a seller about an ad (K-5-09, BR12): a conversation
 * in which both sides wrote (`chat`), or the seller's number or WhatsApp shown to the member
 * while signed in (`reveal`). `at`: when the contact was made (the seller's first reply, or the
 * first reveal).
 */
final readonly class ContactProof
{
    public const string CHAT = 'chat';

    public const string REVEAL = 'reveal';

    public function __construct(
        public string $kind,
        public int $id,
        public int $listingId,
        public int $sellerId,
        public CarbonImmutable $at,
    ) {}
}
