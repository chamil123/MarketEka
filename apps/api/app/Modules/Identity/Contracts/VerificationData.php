<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Carbon\CarbonImmutable;

/**
 * A verification (a business's, K-5-01; or a member's identity, K-5-10) as other modules see it: what was sent, and what staff
 * decided. The papers themselves are read through Verifications::document(), by staff only.
 */
final readonly class VerificationData
{
    /**
     * @param  list<'processing'|'ready'|'failed'>  $documents  each photo sent, in order: being cleaned, ready to view, or unreadable
     */
    public function __construct(
        public int $id,
        public string $publicId,
        public int $memberId,
        /** Verifications::BUSINESS or Verifications::IDENTITY (K-5-10). */
        public string $type,
        public ?int $businessId,
        /** The business's name as the member gave it, which staff check against the papers. */
        public string $name,
        public VerificationDocument $document,
        /** The last four characters of the registration number, kept after the papers are deleted. */
        public ?string $numberEnd,
        public VerificationStatus $status,
        public ?VerificationRejection $reason,
        /** Staff's words to the member, with a rejection or a withdrawal; null: none. */
        public ?string $note,
        public array $documents,
        public ?int $reviewedBy,
        public ?CarbonImmutable $reviewedAt,
        public CarbonImmutable $submittedAt,
        /** The papers were deleted (30 days after the decision, or with the account). */
        public ?CarbonImmutable $documentsDeletedAt,
    ) {}
}
