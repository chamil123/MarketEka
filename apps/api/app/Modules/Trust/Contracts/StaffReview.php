<?php

declare(strict_types=1);

namespace App\Modules\Trust\Contracts;

use Carbon\CarbonImmutable;

/**
 * A review as staff see it in the reviews queue (K-5-09): its words as written, why it waits, and
 * what was decided. Staff never change the words or the rating (BR6).
 */
final readonly class StaffReview
{
    /** @param  list<string>  $tags */
    public function __construct(
        public string $publicId,
        public int $rating,
        public array $tags,
        public ?string $body,
        public ?string $textScript,
        public string $status,
        public ?string $holdReason,
        public ?string $ruleCode,
        public int $reportCount,
        public ?CarbonImmutable $reportedAt,
        public ?string $sellerReply,
        public string $evidenceKind,
        public int $listingId,
        public int $sellerId,
        public ?int $reviewerId,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $decidedAt,
    ) {}
}
