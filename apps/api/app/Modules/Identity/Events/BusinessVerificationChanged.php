<?php

declare(strict_types=1);

namespace App\Modules\Identity\Events;

use App\Modules\Identity\Contracts\VerificationStatus;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Staff decided a business's verification, or withdrew it (K-5-01). Business marks the business,
 * Listings marks the seller's ads (a verified business sells as a trader, and its cards show the
 * badge), Notifications tells the member.
 */
final readonly class BusinessVerificationChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $memberId,
        public ?int $businessId,
        public string $verificationId,
        public VerificationStatus $status,
        /** The business's name, as verified. */
        public string $name,
    ) {}
}
