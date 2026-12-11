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
    ) {}
}
