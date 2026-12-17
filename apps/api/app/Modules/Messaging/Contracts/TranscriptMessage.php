<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

use Carbon\CarbonImmutable;

/**
 * One message of a conversation as a moderator reads it for a report (K-4-08): who sent it, the
 * member's own words as written, the script they wrote in, and the safety warnings it set off
 * (their keys, K-4-05).
 */
final readonly class TranscriptMessage
{
    /**
     * @param  list<string>  $warnings
     */
    public function __construct(
        public string $publicId,
        public int $senderId,
        public string $body,
        public ?string $script,
        public array $warnings,
        public CarbonImmutable $sentAt,
        /** The message is a photo (K-5-12): no words; its bytes through Conversations::image(). */
        public bool $image = false,
        /** An offer or its answer (K-5-13), in place of words: offer, offer_accepted or offer_declined; null otherwise. */
        public ?string $offer = null,
        public ?int $amountMinor = null,
        public ?string $currency = null,
    ) {}
}
